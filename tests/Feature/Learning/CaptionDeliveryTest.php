<?php

namespace Tests\Feature\Learning;

use App\Models\MaterialVersion;
use App\Models\Module;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Page;
use Tests\Support\BuildsLessonRecordings;

class CaptionDeliveryTest extends LearningTestCase
{
    use BuildsLessonRecordings;

    private const VTT = "WEBVTT\n\n00:00:00.000 --> 00:00:01.000\nDistance is displacement over time.\n";

    public function test_timed_captions_and_transcript_follow_private_revision_access(): void
    {
        Storage::fake('academic');
        $lesson = Module::where('offering_id', $this->offering->id)->sole();
        $url = $this->base.'/lessons/'.$lesson->id.'/materials';
        $wav = 'RIFF'.pack('V', 8036).'WAVEfmt '.pack('VvvVVvv', 16, 1, 1, 8000, 8000, 1, 8).'data'.pack('V', 8000).str_repeat("\x80", 8000);
        $data = ['title' => 'Motion laboratory', 'download_allowed' => true, 'transcript' => 'Describe the displacement.'];
        $this->actingAs($this->teacher)->post($url, $data + [
            'file' => UploadedFile::fake()->createWithContent('lab.wav', $wav),
            'caption' => UploadedFile::fake()->createWithContent('lab.vtt', 'No timed captions'),
        ])->assertSessionHasErrors('caption');
        $this->assertCount(0, Storage::disk('academic')->allFiles());
        $this->post($url, $data + [
            'file' => UploadedFile::fake()->createWithContent('lab.wav', $wav),
            'caption' => UploadedFile::fake()->createWithContent('lab.vtt', self::VTT),
        ])->assertSessionHasNoErrors();
        $version = MaterialVersion::whereNotNull('caption_file_id')->sole();
        $this->actingAs($this->learner);
        $shown = $this->shown($this->play, $version);
        $caption = $shown['caption'];

        $this->assertStringContainsString(route('learning.stream', [$this->offering, $version]), $caption);
        $this->assertStringContainsString('caption=1', $caption);
        $this->assertSame($data['transcript'], $shown['transcript']);
        $this->assertStringContainsString('/stream', $shown['media']['src']);

        $response = $this->get($caption)
            ->assertOk()
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('Accept-Ranges', 'bytes');
        $this->assertStringNotContainsString('attachment', (string) $response->headers->get('Content-Disposition'));
        $this->assertSame(self::VTT, $response->streamedContent());

        $span = $this->get($caption, ['Range' => 'bytes=0-5'])->assertStatus(206);
        $this->assertSame(substr(self::VTT, 0, 6), $span->streamedContent());

        $this->actingAs($this->teacher)
            ->post($url.'/'.$version->material_id, ['title' => 'Updated', 'download_allowed' => true, 'body' => 'Corrected text'])
            ->assertSessionHasNoErrors();
        $this->get($caption)->assertOk();
        $this->actingAs($this->learner)->get($caption)->assertNotFound();
        $this->get($this->base)->assertDontSee('Describe the displacement.');
    }

    public function test_a_sealed_recording_still_carries_its_captions_to_the_learner(): void
    {
        Storage::fake('academic');
        $lesson = Module::where('offering_id', $this->offering->id)->sole();
        $this->actingAs($this->teacher)->post($this->base.'/lessons/'.$lesson->id.'/materials', [
            'title' => 'Sealed lecture',
            'download_allowed' => false,
            'file' => UploadedFile::fake()->createWithContent('lecture.mp4', self::MP4),
            'caption' => UploadedFile::fake()->createWithContent('lecture.vtt', self::VTT),
        ])->assertSessionHasNoErrors();
        $version = MaterialVersion::whereNotNull('caption_file_id')->sole();

        $this->actingAs($this->learner);
        $shown = $this->shown($this->play, $version);

        $this->assertNull($shown['download'], 'A recording with downloads shut stays unkept.');
        $this->assertSame(self::VTT, $this->get($shown['caption'])->assertOk()->streamedContent());

        $this->actingAs($this->teacher)
            ->get(route('learning.download', [$this->offering, $version, 'caption' => 1]))
            ->assertNotFound('The track belongs to the player door, not the file door.');
    }

    public function test_staff_learner_preview_filters_drafts_and_entire_unpublished_offerings(): void
    {
        Module::factory()->create(['offering_id' => $this->offering->id, 'position' => 2, 'kind' => 'draft:chapter']);
        $this->actingAs($this->teacher)->get($this->base)->assertInertia(fn (Page $p) => $p->has('lessons', 2));
        $this->get($this->base.'?preview=1')->assertInertia(fn (Page $p) => $p->has('lessons', 1)->where('staff', false));
        $this->offering->forceFill(['status' => 'draft'])->save();
        $this->get($this->base.'?preview=1')->assertInertia(fn (Page $p) => $p->has('lessons', 0));
    }
}
