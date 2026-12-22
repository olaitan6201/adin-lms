<?php

namespace Tests\Feature;

use App\Models\CurriculumAdoption;
use App\Models\ProgrammeLevel;
use App\Models\Student;
use App\Services\Academics\OfficialPlacementRegister;
use App\Services\Academics\PlacementCsvRow;
use Closure;
use Illuminate\Database\Events\QueryExecuted;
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
 * collision rather than as the next review row. A file-backed test passes either way, since SQLite has no row locks
 * to hold — these watch the statements PostgreSQL is asked to run, on the engine that will actually keep them.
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
        $registration = $this->firstThat($spoken, 'official_registrations');
        $history = $this->firstThat($spoken, 'placement_updates');

        $this->assertSame(2, $moved->update_number);
        $this->assertLessThan($history, $registration, 'The place is weighed after the registration is held, not before.');
        $this->assertStringContainsString('for update', $spoken[$registration]);
        $this->assertStringContainsString('for update', $spoken[$history]);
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
