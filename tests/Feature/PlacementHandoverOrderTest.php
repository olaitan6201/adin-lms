<?php

namespace Tests\Feature;

use App\Models\CurriculumAdoption;
use App\Models\ProgrammeLevel;
use App\Models\Student;
use App\Services\Academics\OfficialPlacementRegister;
use App\Services\Academics\PlacementCsvRow;
use Closure;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Support\AcademicAccess;
use Tests\TestCase;

/**
 * The order a handed snapshot is numbered in, which is the half of the lock discipline every engine can show.
 *
 * Numbering a snapshot and queueing a typed row both reach for the learner, the registration beneath them and the
 * review history beneath that. Read from the other end, a handover holds the history while it waits for a learner an
 * upload ahead of it already holds, and each side can only finish if the other gives way. Whether a statement keeps
 * a row is PostgreSQL's to prove — {@see PlacementHandoverLockTest} watches that on the engine with real locks. That
 * the application asks for these statements in the queueing order is its own choice, and shows on a file-backed
 * database too.
 */
final class PlacementHandoverOrderTest extends TestCase
{
    use AcademicAccess, RefreshDatabase;

    public function test_numbering_a_handed_snapshot_reads_the_learner_before_the_registration_and_its_history(): void
    {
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
        $this->assertLessThan($registration, $learner, 'The place is weighed after the learner is held, not before.');
        $this->assertLessThan($history, $registration, 'The history is weighed after the registration is held, not before.');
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
            'REG-ORDER-1', $student->external_student_id, $adoption->academic_pathway_id,
            $adoption->academic_session_id, $adoption->entry_cohort_id, $level->id, $on,
        );
    }

    /**
     * The first statement that reached one table, which is where the order of the read is settled.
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
