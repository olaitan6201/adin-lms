<?php

namespace Tests\Feature\Assessment;

use App\Models\AttemptObservation;
use App\Models\Enrolment;
use App\Models\ExaminationAttempt;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Tests\Support\BuildsStrictHall;

/**
 * The webcam frames the hall keeps only when the lecturer armed them: the gates that let a frame exist,
 * the one reader allowed to open it, and the retention that ends it. Nothing here judges a frame — the
 * platform stores bytes and hands back the same bytes, to nobody but a marker.
 */
final class ProctorFramesTest extends AssessmentCase
{
    use BuildsStrictHall;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('academic');
    }

    public function test_an_unarmed_sitting_records_nothing_and_shows_a_closed_door(): void
    {
        $exam = $this->strictSitting();
        $this->accept($exam);
        $attempt = $this->open($exam);

        $this->feed($attempt)->assertForbidden();
        $this->assertSame(0, AttemptObservation::count());
        $this->assertFalse($this->as($this->candidate())->get("/attempts/$attempt->id")->inertiaProps('snapshot')['armed']);
    }

    public function test_an_armed_camera_has_to_be_accepted_before_it_may_run(): void
    {
        $exam = $this->strictSitting();
        $this->accept($exam);
        $this->conditions($exam, ['record_snapshots' => 1]);
        // Arming the camera changes the accepted rules, and the hall refuses to run on the old acceptance.
        $this->start($exam)->assertSessionHasErrors(['form' => self::HALL_REFUSAL]);

        $this->accept($exam);
        $attempt = $this->open($exam);
        $attempt->forceFill(['acknowledged_at' => null])->save();
        $this->feed($attempt)->assertForbidden();
        $this->assertSame(0, AttemptObservation::count(), 'An unaccepted paper hands nothing to the desk.');
    }

    public function test_a_frame_only_lands_on_the_own_running_attempt_of_the_candidate_posting_it(): void
    {
        $attempt = $this->satUnderCamera();
        $classmate = Enrolment::factory()->create(['offering_id' => $this->offering->id]);
        $this->placeInSet($classmate, $this->set, $this->officer, 2, null, $this->session);

        $this->as($classmate->student->user)
            ->post("/attempts/$attempt->id/observations", ['frame' => $this->jpeg()])
            ->assertNotFound();
        $this->feed($attempt)->assertCreated();
        $this->travel(11)->minutes();
        $this->feed($attempt)->assertConflict();
        $this->assertSame(1, AttemptObservation::count(), 'A paper past its clock keeps no more frames.');
    }

    public function test_the_frame_budget_closes_the_door_at_the_configured_count(): void
    {
        config(['integrity.proctoring.max_frames' => 2]);
        $attempt = $this->satUnderCamera();

        $this->feed($attempt)->assertCreated()->assertJsonStructure(['captured_at']);
        $this->feed($attempt)->assertCreated();
        $this->feed($attempt)->assertConflict();
        $this->assertSame(2, AttemptObservation::count());
        $this->assertSame(
            ['start', 'interval'],
            AttemptObservation::orderBy('id')->get()
                ->map(fn (AttemptObservation $frame): string => $frame->trigger->value)
                ->all(),
            'The platform names why a frame exists; the page never does.',
        );
    }

    public function test_the_paper_carries_the_snapshot_block_the_running_page_reads(): void
    {
        $attempt = $this->satUnderCamera();
        $snapshot = $this->as($this->candidate())->get("/attempts/$attempt->id")->assertOk()->inertiaProps('snapshot');

        $this->assertSame([
            'armed' => true,
            'intervalSeconds' => 120,
            'retentionDays' => 30,
            'uploadUrl' => route('assessment.proctoring.store', $attempt),
        ], $snapshot);
    }

    public function test_the_desk_lists_a_candidates_newest_frames_and_nobody_else_gets_the_page(): void
    {
        $exam = $this->strictSitting(['record_snapshots' => 1, 'auto_submit_on_breach' => 0]);
        $this->accept($exam);
        $attempt = $this->open($exam);

        foreach (range(1, 14) as $tick) {
            $this->feed($attempt)->assertCreated();
            $this->travel(1)->seconds();
        }

        $this->as($this->candidate())->get("/examinations/$exam->id/integrity")->assertForbidden();
        $rows = $this->as($this->marker)->get("/examinations/$exam->id/integrity")->assertOk()->inertiaProps('candidates')[0]['snapshots'];

        $this->assertCount(12, $rows, 'The desk shows a strip, not the whole retention.');
        $this->assertSame(
            AttemptObservation::orderByDesc('captured_at')->orderByDesc('id')->limit(12)->pluck('id')->all(),
            array_column($rows, 'id'),
            'Newest first, and nothing between them is skipped.',
        );
        $this->assertArrayHasKey('at', $rows[0]);
        $this->assertSame(route('assessment.integrity.observation', $rows[0]['id']), $rows[0]['url']);
        $this->assertIsInt($rows[0]['bytes']);
    }

    public function test_only_a_marker_opens_a_frame_and_no_cache_may_keep_it(): void
    {
        $attempt = $this->satUnderCamera();
        $this->feed($attempt)->assertCreated();
        $frame = AttemptObservation::sole();
        $door = "/assessment/integrity/observations/$frame->id";

        $this->as($this->candidate())->get($door)->assertForbidden();
        $response = $this->as($this->marker)->get($door)->assertOk();

        $response->assertHeader('Content-Type', 'image/jpeg');
        $response->assertHeader('Cache-Control', 'max-age=0, no-store, private');
        $this->assertSame($frame->bytes, strlen($response->streamedContent()));
    }

    public function test_a_frame_the_platform_did_not_write_is_answered_as_absent(): void
    {
        $attempt = $this->satUnderCamera();
        $this->feed($attempt)->assertCreated();
        $frame = AttemptObservation::sole();
        Storage::disk('academic')->put($frame->object_key, 'somebody else put this here');

        $this->as($this->marker)->get("/assessment/integrity/observations/$frame->id")->assertNotFound();
    }

    public function test_purge_keeps_the_retention_promise_it_made_and_no_longer(): void
    {
        $attempt = $this->satUnderCamera();
        $this->feed($attempt)->assertCreated();
        $frame = AttemptObservation::sole();

        $this->travel(29)->days();
        $this->artisan('proctor:purge')->assertSuccessful();
        $this->assertSame(1, AttemptObservation::count());
        Storage::disk('academic')->assertExists($frame->object_key);

        $this->travel(2)->days();
        $this->artisan('proctor:purge')->assertSuccessful();
        $this->assertSame(0, AttemptObservation::count());
        Storage::disk('academic')->assertMissing($frame->object_key);
    }

    public function test_a_frame_is_stamped_at_the_instant_taken_and_kept_for_the_retention_promised(): void
    {
        $attempt = $this->satUnderCamera();
        $this->feed($attempt)->assertCreated();
        $frame = AttemptObservation::sole();

        $this->assertLessThanOrEqual(5, abs(now()->getTimestamp() - $frame->captured_at->getTimestamp()), 'The desk stamps the frame when it arrived, not when it expires.');
        $this->assertSame(
            30 * 86400,
            (int) $frame->captured_at->diffInSeconds($frame->expires_at, false),
            'The retention the candidate read is measured from the capture, so it cannot collapse to none.'
        );
    }

    /** A running attempt under an armed camera, with its rules accepted the way the hall insists. */
    private function satUnderCamera(): ExaminationAttempt
    {
        $exam = $this->strictSitting(['record_snapshots' => 1, 'auto_submit_on_breach' => 0]);
        $this->accept($exam);

        return $this->open($exam);
    }

    /** The candidate's own frame upload, through the door no page may widen. */
    private function feed(ExaminationAttempt $attempt): TestResponse
    {
        return $this->as($this->candidate())->post("/attempts/$attempt->id/observations", ['frame' => $this->jpeg()]);
    }

    /** A real 64x48 JPEG, so `image` and `mimes:jpeg` decide on bytes rather than on a name. */
    private function jpeg(): UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'ws-h-frame').'.jpg';
        $image = imagecreatetruecolor(64, 48);
        imagejpeg($image, $path);
        imagedestroy($image);

        return new UploadedFile($path, 'frame.jpg', 'image/jpeg', null, true);
    }
}
