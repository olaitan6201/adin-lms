<?php

namespace Tests\Feature\Learning;

use App\Models\MaterialVersion;
use App\Models\Offering;
use App\Models\User;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Inertia\Testing\AssertableInertia as Page;
use Tests\Support\BuildsLessonRecordings;

/**
 * Watching a lesson recording and taking a file away are two different permissions.
 *
 * A released lesson always streams its own audio and video, whatever `download_allowed` says, and a
 * recording is never handed out as a file to anybody — not to a learner, not to the lecturer who uploaded
 * it, not with a query parameter switched on. The stream address is signed and expires, and the release
 * rule is re-checked on every request, so a copied address buys nothing once the page that minted it is
 * gone or the learner has lost the lesson.
 */
class MediaStreamTest extends LearningTestCase
{
    use BuildsLessonRecordings;

    protected function setUp(): void
    {
        // One PHPUnit process serves every file, and `$this->travel()` leaves Carbon frozen until something
        // restores it, so an earlier test's shift can be inherited here. Start from the real clock, and hand
        // the real clock back (see tearDown) rather than widening another file's drift.
        $this->travelBack();
        parent::setUp();
        Storage::fake('academic');
    }

    protected function tearDown(): void
    {
        $this->travelBack();
        parent::tearDown();
    }

    public function test_a_learner_streams_the_recording_when_downloads_are_disabled(): void
    {
        $version = $this->attach('Week 4 recording', 'lecture.mp4', self::MP4, downloads: false);
        $this->actingAs($this->learner);
        $shown = $this->shown($this->play, $version);

        $this->assertSame('video/mp4', $shown['media']['type']);
        $this->assertStringContainsString('/stream', $shown['media']['src']);
        $this->assertNull($shown['download'], 'A recording is never offered as a file to keep.');

        $response = $this->get($shown['media']['src'])
            ->assertOk()
            ->assertHeader('Content-Type', 'video/mp4')
            ->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'));
        $this->assertStringNotContainsString('attachment', (string) $response->headers->get('Content-Disposition'));
        $this->assertSame(self::MP4, $response->streamedContent());
    }

    public function test_the_stream_answers_with_the_bytes_a_player_asks_for(): void
    {
        $version = $this->attach('Week 7 recording', 'lecture.mp4', self::MP4, downloads: false);
        $this->actingAs($this->learner);
        $source = $this->shown($this->play, $version)['media']['src'];
        $size = strlen(self::MP4);

        $whole = $this->get($source)->assertOk()->assertHeader('Accept-Ranges', 'bytes');
        $this->assertSame((string) $size, $whole->headers->get('Content-Length'));
        $this->assertSame(self::MP4, $whole->streamedContent());

        $head = $this->get($source, ['Range' => 'bytes=0-3'])
            ->assertStatus(206)
            ->assertHeader('Content-Range', "bytes 0-3/$size");
        $this->assertSame(substr(self::MP4, 0, 4), $head->streamedContent());

        $tail = $this->get($source, ['Range' => 'bytes=4-'])->assertStatus(206);
        $this->assertSame(substr(self::MP4, 4), $tail->streamedContent());

        $suffix = $this->get($source, ['Range' => 'bytes=-2'])->assertStatus(206);
        $this->assertSame(substr(self::MP4, -2), $suffix->streamedContent());

        $clamped = $this->get($source, ['Range' => "bytes=4-$size"])->assertStatus(206);
        $this->assertSame(substr(self::MP4, 4), $clamped->streamedContent());
    }

    public function test_a_range_past_the_end_is_refused_and_a_shape_this_door_cannot_read_is_answered_in_full(): void
    {
        $version = $this->attach('Week 8 recording', 'lecture.mp4', self::MP4, downloads: false);
        $this->actingAs($this->learner);
        $source = $this->shown($this->play, $version)['media']['src'];
        $size = strlen(self::MP4);

        $refusal = $this->get($source, ['Range' => 'bytes=999-'])
            ->assertStatus(416)
            ->assertHeader('Content-Range', "bytes */$size")
            ->assertHeader('Accept-Ranges', 'bytes');
        $this->assertSame('', $refusal->streamedContent(), 'A refusal is sent and writes no bytes.');

        foreach (['items=0-3', 'bytes=0-1,4-5', 'bytes=abc', 'bytes='] as $header) {
            $response = $this->get($source, ['Range' => $header])->assertOk();
            $this->assertSame(self::MP4, $response->streamedContent());
        }
    }

    public function test_lecture_audio_and_video_are_never_handed_out_as_files(): void
    {
        $recordings = [
            $this->attach('Recorded lecture', 'lecture.mp4', self::MP4, downloads: true),
            $this->attach('Recorded audio', 'lecture.mp3', self::MP3, downloads: true),
        ];

        foreach ($recordings as $version) {
            $file = route('learning.download', [$this->offering, $version]);
            $this->actingAs($this->learner);
            $this->assertNeverAttachment($file);
            $this->assertNull($this->shown($this->play, $version)['download']);
            $this->actingAs($this->teacher);
            $this->assertNeverAttachment($file);
        }
    }

    public function test_a_document_is_handed_over_only_while_the_lecturer_allows_it(): void
    {
        $version = $this->attach('Lab sheet', 'sheet.py', self::DOCUMENT, downloads: true);
        $file = route('learning.download', [$this->offering, $version]);
        $this->actingAs($this->learner);
        $this->assertSame($file, $this->shown($this->play, $version)['download']);
        $this->get($file)->assertDownload('sheet.py');

        $version->material->forceFill(['download_allowed' => false])->save();
        $this->assertNull($this->shown($this->play, $version)['download']);
        $this->get($file)->assertNotFound();
        $this->get($file.'?preview=1')->assertNotFound();
        $this->actingAs($this->teacher)->get($file)->assertDownload('sheet.py');
    }

    public function test_a_picture_stays_in_the_lesson_when_downloads_are_disabled(): void
    {
        $version = $this->attach('Circuit diagram', 'diagram.png', self::PNG, downloads: false);
        $this->actingAs($this->learner);
        $shown = $this->shown($this->play, $version);

        $this->assertNull($shown['download']);
        $this->assertNotNull($shown['image']);
        $this->get($shown['image'])
            ->assertOk()
            ->assertHeader('Content-Type', 'image/png')
            ->assertHeader('X-Content-Type-Options', 'nosniff');
    }

    public function test_a_stream_source_needs_a_signed_address_and_still_needs_the_reader(): void
    {
        $version = $this->attach('Week 5 recording', 'lecture.mp4', self::MP4, downloads: false);
        $source = URL::temporarySignedRoute(
            'learning.stream',
            now()->addHours(6),
            ['offering' => $this->offering->id, 'version' => $version->id],
        );
        $this->asGuest();
        $this->get($source)->assertRedirect(route('login'));
        $this->actingAs(User::factory()->create())->get($source)->assertNotFound();
        $this->actingAs($this->learner)->get($source)->assertOk();
        $this->get(route('learning.stream', [$this->offering, $version]))->assertForbidden();
        $this->get($source.'&preview=1')->assertForbidden();
        $this->get($source.'&caption=1')->assertForbidden();
        $other = Offering::whereExternalOfferingId('DEMO-CSC102-2026-1')->firstOrFail();
        $this->get(str_replace((string) $this->offering->id, (string) $other->id, $source))->assertForbidden();
    }

    public function test_a_stream_source_stops_working_after_it_expires_or_the_lesson_is_lost(): void
    {
        $version = $this->attach('Week 6 recording', 'lecture.mp4', self::MP4, downloads: false);
        $this->actingAs($this->learner);
        $source = $this->shown($this->play, $version)['media']['src'];
        $this->get($source)->assertOk();

        $this->travel(7)->hours();
        $this->get($source)->assertForbidden();
        $this->travelBack();

        MaterialVersion::factory()->create(['material_id' => $version->material_id, 'revision' => 2]);
        $this->get($source)->assertNotFound();
        MaterialVersion::whereMaterialId($version->material_id)->whereRevision(2)->delete();
        $this->get($source)->assertOk();
        $this->withdraw();
        $this->get($source)->assertNotFound();
    }

    public function test_the_content_desk_and_its_learner_preview_keep_streaming_the_recording(): void
    {
        $version = $this->attach('Rehearsed lecture', 'lecture.mp4', self::MP4, downloads: false);
        $this->actingAs($this->teacher);

        foreach ([$this->base, $this->base.'?preview=1'] as $page) {
            $source = $this->shown($page, $version)['media']['src'];
            $this->assertNotNull($source);
            $this->get($source)->assertOk()->assertHeader('Content-Type', 'video/mp4');
        }
    }

    public function test_the_offline_library_never_lists_a_recording(): void
    {
        $this->attach('Lecture recording', 'lecture.mp4', self::MP4, downloads: true);
        $this->actingAs($this->learner)
            ->get('/student/downloads')
            ->assertInertia(fn (Page $p) => $p->has('materials', 0)->where('summary.fileCount', 0));

        $document = $this->attach('Lab sheet', 'sheet.py', self::DOCUMENT, downloads: true);
        $this->actingAs($this->learner)
            ->get('/student/downloads')
            ->assertInertia(fn (Page $p) => $p
                ->has('materials', 1)
                ->where('materials.0.filename', 'sheet.py')
                ->where('materials.0.download', route('learning.download', [$this->offering, $document])));
    }
}
