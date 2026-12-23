<?php

namespace Tests\Feature;

use App\Models\CurriculumAdoption;
use App\Models\ProgrammeLevel;
use App\Models\Student;
use App\Services\Academics\OfficialPlacementRegister;
use App\Services\Academics\PlacementCsvRow;
use Closure;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Group;
use Tests\Support\AcademicAccess;
use Tests\Support\GateBank;
use Tests\TestCase;

/**
 * The lock a handed snapshot needs before it claims a place, which SQLite cannot show.
 *
 * Numbering a snapshot reads the row the registration's history ends on, and that read has to be the locked one: an
 * unlocked answer lets two snapshots handed in the same moment claim the same place, so the second arrives as a
 * collision rather than as the next review row. For a number the registers have not minted yet there is no
 * registration row to hold at all, and the learner's own row is what keeps two handovers apart. A file-backed test
 * passes either way, since SQLite has no row locks to hold — these watch the statements PostgreSQL is asked to run,
 * on the engine that will actually keep them. Which statements are asked for, in what order, is portable and is
 * held by {@see PlacementHandoverOrderTest}.
 */
#[Group('row-lock')]
final class PlacementHandoverLockTest extends TestCase
{
    private const CODE = 'REG-GATE-1';

    use AcademicAccess, GateBank;

    public function test_numbering_a_handed_snapshot_locks_the_registration_before_it_reads_the_history(): void
    {
        $this->openGateDatabase();
        $actor = $this->academicUser('registrar');
        $snapshot = $this->snapshotter();
        $register = app(OfficialPlacementRegister::class);
        $register->queueNext($actor, $snapshot(now()->startOfYear()->toDateString()));

        $spoken = [];
        DB::listen(function (QueryExecuted $query) use (&$spoken): void {
            $spoken[] = strtolower($query->sql);
        });

        $moved = $register->queueNext($actor, $snapshot(now()->startOfYear()->addDays(4)->toDateString()));
        $learner = $this->firstThat($spoken, 'students');
        $registration = $this->firstThat($spoken, 'official_registrations');
        $history = $this->firstThat($spoken, 'placement_updates');

        $this->assertSame(2, $moved->update_number);
        $this->assertLessThan($registration, $learner, 'The history is weighed after the learner is held, not before.');
        $this->assertLessThan($history, $registration, 'The place is weighed after the registration is held, not before.');
        $this->assertStringContainsString('for update', $spoken[$learner]);
        $this->assertStringContainsString('for update', $spoken[$registration]);
        $this->assertStringContainsString('for update', $spoken[$history]);
    }

    public function test_numbering_a_handed_snapshot_waits_for_a_learner_row_another_write_holds(): void
    {
        $this->openGateDatabase();
        $actor = $this->academicUser('registrar');
        $snapshot = $this->snapshotter();
        $standing = $snapshot(now()->startOfYear()->toDateString());
        $register = app(OfficialPlacementRegister::class);

        // A registration the registers do not hold yet is numbered with no row to lock, so the learner's own row is
        // the only thing two handovers of that number can be made to wait behind. A numbering that does not hold it
        // answers here at once, and both snapshots are told the same first place is free.
        $holder = DB::connection(self::HOLDER);
        $holder->beginTransaction();
        $holder->table('students')->where('external_student_id', $standing->studentId)->lockForUpdate()->first();
        DB::connection(self::GATE)->statement("set lock_timeout = '500ms'");

        try {
            try {
                $register->queueNext($actor, $standing);
                $this->fail('The handover numbered a snapshot while another connection held the learner row.');
            } catch (QueryException $waited) {
                $this->assertStringContainsString('canceling statement due to lock timeout', $waited->getMessage());
            }
        } finally {
            $holder->rollBack();
            DB::connection(self::GATE)->statement('set lock_timeout = 0');
        }

        // Once the row is free the same handover completes, which is the number the wait was there to keep single.
        $this->assertSame(1, $register->queueNext($actor, $standing)->update_number);
    }

    public function test_a_report_reads_the_same_history_without_holding_a_row(): void
    {
        $this->openGateDatabase();
        $actor = $this->academicUser('registrar');
        $snapshot = $this->snapshotter();
        $standing = $snapshot(now()->startOfYear()->toDateString());
        $register = app(OfficialPlacementRegister::class);
        $register->queueNext($actor, $standing);

        $spoken = [];
        DB::listen(function (QueryExecuted $query) use (&$spoken): void {
            $spoken[] = strtolower($query->sql);
        });

        $this->assertTrue($register->current($standing));
        foreach ($spoken as $query) {
            $this->assertStringNotContainsString('for update', $query, 'A report stands between no one and nothing.');
        }
    }

    /**
     * One registration's standing as a source states it, dated at whichever moment the test hands it over.
     *
     * @return Closure(string): PlacementCsvRow
     */
    private function snapshotter(): Closure
    {
        $adoption = CurriculumAdoption::factory()->create();
        $student = Student::factory()->create();
        $level = ProgrammeLevel::factory()
            ->for($adoption->activeDecision->academicPathway->programme, 'programme')
            ->create();

        return fn (string $on): PlacementCsvRow => PlacementCsvRow::snapshot(
            self::CODE, $student->external_student_id, $adoption->academic_pathway_id,
            $adoption->academic_session_id, $adoption->entry_cohort_id, $level->id, $on,
        );
    }

    /**
     * The first statement that reached one table, which is where the order of the read and its lock is settled.
     *
     * @param  list<string>  $spoken
     */
    private function firstThat(array $spoken, string $table): int
    {
        foreach ($spoken as $index => $query) {
            if (str_contains($query, $table)) {
                return $index;
            }
        }

        $this->fail('The handover never read '.$table.'.');
    }
}
