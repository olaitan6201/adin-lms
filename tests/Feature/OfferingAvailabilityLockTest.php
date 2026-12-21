<?php

namespace Tests\Feature;

use App\Enums\OfferingStatus;
use App\Models\Enrolment;
use App\Services\Assessment\StartAttempt;
use App\Services\Assessment\SubmissionIntake;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use PHPUnit\Framework\Attributes\Group;
use Tests\Support\BuildsOfferingAssessments;
use Tests\Support\GateBank;
use Tests\TestCase;

#[Group('row-lock')]
final class OfferingAvailabilityLockTest extends TestCase
{
    use BuildsOfferingAssessments, GateBank;

    protected function setUp(): void
    {
        parent::setUp();
        $this->openGateDatabase();
        Queue::fake();
        $this->buildOfferingAssessments();
        $this->actingAs($this->learner->student->user);
    }

    public function test_exam_start_waits_for_publication_state_and_preserves_an_existing_attempt(): void
    {
        $exam = $this->availabilityExam();
        $this->holdPublishedOffering();
        try {
            $this->assertLockTimeout(fn () => $this->post("/examinations/$exam->id/start"));
            $this->assertDatabaseCount('examination_attempts', 0);
        } finally {
            $this->releasePublishedOffering();
        }

        DB::beginTransaction();
        try {
            $attempt = app(StartAttempt::class)->run($this->learner->student->user, $exam);
            $this->assertWithdrawalWaits();
            DB::commit();
        } finally {
            if (DB::transactionLevel() > 0) {
                DB::rollBack();
            }
        }

        $this->withdrawOffering();
        $this->post("/examinations/$exam->id/start")->assertRedirect("/attempts/$attempt->id");
        $other = Enrolment::factory()->create(['offering_id' => $this->offering->id]);
        $this->actingAs($other->student->user)->post("/examinations/$exam->id/start")->assertNotFound();
        $this->assertDatabaseCount('examination_attempts', 1);
        $this->assertDatabaseCount('attempt_questions', 1);
        $this->assertSame($attempt->started_at->toIso8601String(), $attempt->fresh()->started_at->toIso8601String());
    }

    public function test_submission_waits_for_publication_state_and_preserves_committed_history(): void
    {
        $assignment = $this->availabilityAssignment();
        $this->holdPublishedOffering();
        try {
            $this->assertLockTimeout(fn () => $this->post("/assignments/$assignment->id", ['body' => 'Answer.']));
            $this->assertDatabaseCount('submissions', 0);
            $this->assertDatabaseCount('submission_versions', 0);
        } finally {
            $this->releasePublishedOffering();
        }

        DB::beginTransaction();
        try {
            $version = app(SubmissionIntake::class)->accept($assignment, $this->learner->student->user, 'Answer.', null, null, null);
            $this->assertWithdrawalWaits();
            DB::commit();
        } finally {
            if (DB::transactionLevel() > 0) {
                DB::rollBack();
            }
        }

        $this->withdrawOffering();
        $this->post("/assignments/$assignment->id", ['body' => 'Replacement.'])->assertNotFound();
        $this->assertDatabaseCount('submissions', 1);
        $this->assertDatabaseCount('submission_versions', 1);
        $this->assertDatabaseCount('submission_recipients', 1);
        $this->assertSame('Answer.', $version->fresh()->body);
        $this->assertNotNull($version->fresh()->receipt);
        $this->get("/assignments/$assignment->id")->assertOk()->assertSee('Answer.');
    }

    private function holdPublishedOffering(): void
    {
        $holder = DB::connection(self::HOLDER);
        $holder->beginTransaction();
        $holder->table('offerings')->where('id', $this->offering->id)->sharedLock()->first();
        DB::statement("set lock_timeout = '500ms'");
    }

    private function releasePublishedOffering(): void
    {
        DB::connection(self::HOLDER)->rollBack();
        DB::statement('set lock_timeout = 0');
    }

    private function assertWithdrawalWaits(): void
    {
        $holder = DB::connection(self::HOLDER);
        $holder->statement("set lock_timeout = '500ms'");
        try {
            $this->assertLockTimeout(fn () => $this->withdrawOffering());
        } finally {
            $holder->statement('set lock_timeout = 0');
        }
    }

    private function withdrawOffering(): void
    {
        DB::connection(self::HOLDER)->table('offerings')->where('id', $this->offering->id)
            ->update(['status' => OfferingStatus::Unpublished->value]);
    }

    private function assertLockTimeout(callable $write): void
    {
        $this->withoutExceptionHandling();
        try {
            $write();
            $this->fail('The write answered while the offering row was held by another connection.');
        } catch (QueryException $error) {
            $this->assertStringContainsString('canceling statement due to lock timeout', $error->getMessage());
        } finally {
            $this->withExceptionHandling();
        }
    }
}
