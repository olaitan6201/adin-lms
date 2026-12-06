<?php

namespace Tests\Feature;

use App\Models\File;
use App\Models\QuestionVersion;
use App\Services\Assessment\PrivateFigures;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Tests\Feature\Assessment\AssessmentCase;
use Tests\Support\BuildsCbtDesk;

/**
 * The figure a question text cites: the upload ceiling, the private store, the signed serving boundary and
 * the canonical path the version column keeps.
 */
class CbtFigureTest extends AssessmentCase
{
    use BuildsCbtDesk;

    private const CEILING_KILOBYTES = 2048;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('academic');
        Storage::fake('public');
    }

    public function test_an_uploaded_figure_answers_with_the_canonical_path_and_lands_on_the_academic_disk(): void
    {
        $response = $this->as($this->officer)->postJson('/admin/cbt/figures', [
            'figure' => UploadedFile::fake()->image('growth chart.png'),
        ]);

        $file = File::sole();
        $response->assertOk()
            ->assertJsonCount(2)
            ->assertJsonPath('src', '/cbt/figures/'.$file->id)
            ->assertJsonPath('alt', 'growth_chart.png')
            ->assertHeaderContains('Cache-Control', 'no-store')
            ->assertHeaderContains('Cache-Control', 'private');
        $this->assertSame('image/png', $file->media_type);
        $this->assertSame('validated', $file->validation_status);
        $this->assertStringStartsWith('assessments/figures/', $file->object_key);
        Storage::disk('academic')->assertExists($file->object_key);
        $this->assertSame([], Storage::disk('public')->allFiles());
        $this->assertSame('private', Storage::disk('academic')->getVisibility($file->object_key));
    }

    public function test_a_figure_at_the_two_megabyte_ceiling_is_taken_and_one_byte_more_is_not(): void
    {
        $this->as($this->officer)->postJson('/admin/cbt/figures', [
            'figure' => UploadedFile::fake()->image('edge.png')->size(self::CEILING_KILOBYTES),
        ])->assertOk();
        $this->assertSame(1, File::count());

        $this->as($this->officer)->postJson('/admin/cbt/figures', [
            'figure' => UploadedFile::fake()->image('heavy.png')->size(self::CEILING_KILOBYTES + 1),
        ])->assertStatus(422)->assertJsonValidationErrors('figure');
        $this->assertSame(1, File::count());
    }

    public function test_a_file_that_is_not_a_picture_is_refused_without_a_row_or_an_object(): void
    {
        $this->as($this->marker)->postJson('/lecturer/cbt/figures', [
            'figure' => UploadedFile::fake()->create('scan.pdf', 12, 'application/pdf'),
        ])->assertStatus(422)->assertJsonValidationErrors('figure');
        $this->assertSame(0, File::count());
        $this->assertSame([], Storage::disk('academic')->allFiles());
    }

    public function test_the_figure_endpoints_close_on_accounts_that_do_not_own_the_desk(): void
    {
        $this->as($this->member->student->user)
            ->postJson("/courses/{$this->offering->id}/question-banks/figures", [
                'figure' => UploadedFile::fake()->image('chart.png'),
            ])->assertNotFound();
        $this->postJson('/lecturer/cbt/figures', ['figure' => UploadedFile::fake()->image('chart.png')])
            ->assertForbidden();
        $this->assertSame(0, File::count());
    }

    public function test_a_figure_streams_only_to_a_signed_request_from_a_live_session(): void
    {
        $file = $this->uploadFigure();
        $figures = app(PrivateFigures::class);
        $signed = URL::temporarySignedRoute('cbt.figures.show', now()->addHour(), ['file' => $file->id]);

        $this->as($this->officer)->get('/cbt/figures/'.$file->id)->assertForbidden();

        $response = $this->as($this->officer)->get($signed);
        $response->assertOk()
            ->assertHeader('Content-Type', 'image/png')
            ->assertHeaderContains('Cache-Control', 'no-store')
            ->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->assertSame(Storage::disk('academic')->get($file->object_key), $response->streamedContent());

        $stale = URL::temporarySignedRoute('cbt.figures.show', now()->subMinute(), ['file' => $file->id]);
        $this->as($this->officer)->get($stale)->assertForbidden();
        $this->assertStringContainsString('expires=', $figures->signed($figures->path($file)));

        auth()->logout();
        $this->get($signed)->assertRedirect('/login');
        $this->assertSame($file->id, File::sole()->id);
    }

    public function test_canonical_collapses_an_absolute_signed_figure_url_back_to_the_stored_path(): void
    {
        $file = $this->uploadFigure();
        $figures = app(PrivateFigures::class);
        $canonical = $figures->path($file);
        $rendered = $figures->signed("Look at ![Growth]({$canonical}) then ![Again]({$canonical}).");

        $this->assertStringContainsString('expires=', $rendered);
        $this->assertStringContainsString('signature=', $rendered);
        $this->assertStringContainsString('(http://', $rendered);
        $this->assertSame(
            'Look at ![Growth]('.$canonical.') then ![Again]('.$canonical.').',
            $figures->canonical($rendered),
        );
        $foreign = 'http://other-host.test'.$canonical.'?expires=1&signature=abc';
        $this->assertSame('See ('.$canonical.').', $figures->canonical('See ('.$foreign.').'));
    }

    public function test_a_prompt_posted_back_with_signed_figure_urls_is_stored_on_the_canonical_path(): void
    {
        $file = $this->uploadFigure();
        $figures = app(PrivateFigures::class);
        $quoted = $figures->signed('![Growth]('.$figures->path($file).')');

        $this->as($this->officer)->post('/admin/cbt/questions', [
            'course' => $this->offering->curriculumCourse->course_id,
            'topic' => 'Pictures',
            'kind' => 'mcq',
            'prompt' => 'Read the picture: '.$quoted,
            'options' => ['Up', 'Down'],
            'accepted' => 'Up',
        ])->assertSessionHasNoErrors();

        $this->assertSame(
            'Read the picture: ![Growth]('.$figures->path($file).')',
            QuestionVersion::sole()->prompt,
        );
    }

    private function uploadFigure(): File
    {
        $this->as($this->officer)->postJson('/admin/cbt/figures', [
            'figure' => UploadedFile::fake()->image('growth chart.png'),
        ])->assertOk();

        return File::sole();
    }
}
