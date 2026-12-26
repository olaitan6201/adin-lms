<?php

namespace Tests\Feature\Assessment;

use App\Enums\OfferingStatus;
use App\Models\Accommodation;
use App\Models\AssessmentItem;
use App\Models\AttemptQuestion;
use App\Models\CurriculumCourse;
use App\Models\Enrolment;
use App\Models\Examination;
use App\Models\ExaminationAttempt;
use App\Models\ExamSlot;
use App\Models\Gradebook;
use App\Models\GradingPolicy;
use App\Models\Offering;
use App\Models\Question;
use App\Models\QuestionBank;
use App\Models\QuestionVersion;
use App\Models\Semester;
use App\Models\User;
use App\Services\Assessment\StartAttempt;
use Database\Seeders\AuthoritySeeder;
use Illuminate\Database\DeadlockException;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\GateBank;
use Tests\TestCase;

/**
 * The last-attempt allocation is decided inside a row lock, on an engine that has row locks.
 *
 * {@see AttemptRaceTest} forks two connections over a SQLite file, which is the only way to make that engine
 * serialise writers at all: it has no `FOR UPDATE`, so its run proves the reservation and not the lock. This is the
 * same question asked where the clause is real — a second connection holds the sitting's row exclusively, and a
 * start that would have to read the attempts already filed has to wait for it rather than answer from a snapshot
 * taken before the first writer committed. A start that finished beside the held row would allocate a second
 * ordinal the institution never agreed to.
 *
 * See `Tests\Support\GateBank` for the database and the lock that make the wait observable; these skip on the
 * suite's SQLite.
 */
#[Group('row-lock')]
final class AttemptStartLockTest extends TestCase
{
    use GateBank;

    private Offering $offering;

    private User $learner;

    private Enrolment $seat;

    private Examination $exam;

    protected function setUp(): void
    {
        parent::setUp();
        $this->openGateDatabase();
        $entry = CurriculumCourse::factory()->create();
        $this->offering = Offering::factory()->create(['curriculum_course_id' => $entry->id]);
        $this->seat = Enrolment::factory()->create(['offering_id' => $this->offering->id]);
        $this->learner = $this->seat->student->user;
        $this->publishOffering();
        $this->exam = $this->singleAttemptPaper($entry);
    }

    #[Test]
    public function a_start_gives_up_on_the_sitting_row_that_allocates_its_ordinal(): void
    {
        $this->holdExamRow();

        $this->assertWaitsForTheSittingRow(fn () => app(StartAttempt::class)->run($this->learner, $this->exam));
        $this->assertSame(0, ExaminationAttempt::count(), 'A start that timed out wrote no attempt.');

        $this->releaseExamRow();
        $this->assertSame(0, ExaminationAttempt::count(), 'Releasing the row wrote nothing the start had declined to write.');

        $started = app(StartAttempt::class)->run($this->learner, $this->exam);
        $this->assertSame(1, $started->ordinal);
        $this->assertSame(1, ExaminationAttempt::count(), 'The held row, not the load, was what stopped the start.');
    }

    /**
     * What the wait buys: once the sitting is free, the paper opens once and the next request is handed the
     * attempt already in flight rather than a second ordinal the sitting's limit has no room for.
     */
    #[Test]
    public function the_allocations_a_competing_writer_left_behind_are_reconciled_when_it_finishes(): void
    {
        $this->holdExamRow();
        $this->assertWaitsForTheSittingRow(fn () => app(StartAttempt::class)->run($this->learner, $this->exam));
        $this->releaseExamRow();

        $first = app(StartAttempt::class)->run($this->learner, $this->exam);
        $again = app(StartAttempt::class)->run($this->learner, $this->exam);

        $this->assertSame($first->id, $again->id);
        $this->assertSame(1, ExaminationAttempt::count());
        $this->assertSame(1, AttemptQuestion::count());
    }

    /**
     * The override that raises one learner's limits is written under the same sitting lock a start takes, so an
     * officer cannot slip a third attempt between two starts that already counted against the old limit.
     */
    #[Test]
    public function an_individual_override_waits_for_the_sitting_row_whose_rules_it_changes(): void
    {
        $officer = User::factory()->create();
        // The gate database is migrated, not seeded, so the role the operator hands over has no row to grant
        // until the catalogue that defines it is written. `seed()` is the path that catalogue needs: it runs the
        // seeder unguarded, the way `db:seed` always has.
        $this->seed(AuthoritySeeder::class);
        $this->artisan('authority:grant', [
            'user' => $officer->id,
            'role' => 'examination_officer',
            'scope' => 'institution',
        ])->assertSuccessful();

        $this->holdExamRow();
        $this->assertWaitsForTheSittingRow(
            fn () => $this->postOverride($officer),
            'The override wrote a rule while another connection held the sitting row.',
        );
        $this->assertSame(0, Accommodation::count(), 'An override that gave up on the held row wrote no rule.');

        $this->releaseExamRow();
        $this->postOverride($officer)->assertRedirect();
        $this->assertSame(3, Accommodation::sole()->overrides['max_attempts']);
    }

    private function publishOffering(): void
    {
        $this->offering->forceFill([
            'status' => OfferingStatus::Published,
            'semester_id' => Semester::factory()->create()->id,
            'section' => 'A',
            'delivery_mode' => 'online',
            'approved_by' => User::factory()->create()->id,
            'approved_at' => now(),
        ])->save();
    }

    private function singleAttemptPaper(CurriculumCourse $entry): Examination
    {
        $book = Gradebook::forceCreate([
            'offering_id' => $this->offering->id,
            'policy_id' => GradingPolicy::forceCreate([
                'name' => 'Gate',
                'version' => 1,
                'rounding_rule' => 'half_up',
            ])->id,
        ]);
        $item = AssessmentItem::forceCreate([
            'gradebook_id' => $book->id,
            'kind' => 'exam',
            'title' => 'Gate paper',
            'maximum_score' => 10,
            'weight_percent' => 100,
        ]);
        $exam = Examination::forceCreate([
            'item_id' => $item->id,
            'duration_seconds' => 600,
            'max_attempts' => 1,
            'shuffle_options' => false,
            'opens_at' => now()->subHour(),
            'closes_at' => now()->addHour(),
        ]);
        $question = Question::forceCreate([
            'bank_id' => QuestionBank::forceCreate([
                'course_id' => $entry->course_id,
                'topic' => 'Concurrency',
            ])->id,
        ]);
        QuestionVersion::forceCreate([
            'question_id' => $question->id,
            'revision' => 1,
            'kind' => 'essay',
            'prompt' => 'Explain',
        ]);
        ExamSlot::forceCreate([
            'exam_id' => $exam->id,
            'position' => 1,
            'question_id' => $question->id,
            'points' => 10,
        ]);

        return $exam;
    }

    /**
     * The officer's door that raises one learner's limits, posted as that officer.
     *
     * An institution-granted officer is served behind an authenticator step, and that step redirects a write away
     * from its controller before it ever names a row. The session says the step was taken, because what this
     * fixture studies is the lock the write holds and not the door that admits it.
     */
    private function postOverride(User $officer): TestResponse
    {
        return $this->actingAs($officer)->withSession(['security.mfa_user' => $officer->id])
            ->post(route('assessment.accommodate', $this->exam), [
                'enrolment' => $this->seat->id,
                'duration_seconds' => 900,
                'max_attempts' => 3,
                'opens_at' => now()->subHour()->toIso8601String(),
                'closes_at' => now()->addHour()->toIso8601String(),
            ]);
    }

    /**
     * Hold the sitting exclusively, which is the lock {@see StartAttempt} takes before it reads what attempts the
     * learner already has. A shared hold would not stop another shared reader and would prove nothing.
     */
    private function holdExamRow(): void
    {
        $holder = DB::connection(self::HOLDER);
        $holder->beginTransaction();
        $holder->table('examinations')->where('id', $this->exam->id)->lockForUpdate()->get(['id']);
        $this->waitBriefly();
    }

    private function releaseExamRow(): void
    {
        DB::connection(self::HOLDER)->rollback();
        $this->stopWaiting();
    }

    /**
     * The write has to be the thing that gives up on the row, rather than answering from a snapshot taken before the
     * holder committed. The exception handler is lifted for the duration so a write made over HTTP is read by the
     * same words as one called straight on the service: the driver's lock-timeout error reaching the test, instead
     * of a page the assertions would have to guess the meaning of.
     */
    private function assertWaitsForTheSittingRow(callable $write, string $finished = 'The start allocated an attempt while another connection held the sitting row.'): void
    {
        $this->withoutExceptionHandling();

        try {
            $result = $write();
        } catch (DeadlockException|QueryException $refused) {
            $this->assertStringContainsString($this->lockWaitMessage(), $refused->getMessage());

            return;
        } finally {
            $this->withExceptionHandling();
        }

        if ($result instanceof TestResponse) {
            $this->assertStringNotContainsString(
                'security/challenge',
                (string) $result->headers->get('Location'),
                'The override was turned away at the security challenge, so it never asked for the held row.',
            );
        }

        $this->fail($finished);
    }
}
