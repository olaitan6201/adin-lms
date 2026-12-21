<?php

namespace Tests\Feature;

use App\Enums\CurriculumDecision;
use App\Enums\CurriculumStatus;
use App\Models\CourseRevision;
use App\Services\Academics\CurriculumApproval;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Group;
use Tests\Support\AcademicAccess;
use Tests\Support\BuildsCoreCompatibilityGraph;
use Tests\Support\GateBank;
use Tests\TestCase;

#[Group('row-lock')]
final class CurriculumApprovalLockTest extends TestCase
{
    use AcademicAccess, BuildsCoreCompatibilityGraph, GateBank;

    public function test_a_pathway_decision_waits_for_the_rows_that_readies_it(): void
    {
        $this->openGateDatabase();
        $actor = $this->academicUser('super_admin');
        $plan = $this->pathwayVersion(CurriculumStatus::Draft);
        $entry = $this->fullAssignment($plan);
        $revision = CourseRevision::findOrFail($entry->course_revision_id);
        $approval = app(CurriculumApproval::class);
        $approval->change($revision, CurriculumDecision::Review, CurriculumStatus::Draft, $actor);
        $approval->change($revision, CurriculumDecision::Approve, CurriculumStatus::Reviewed, $actor);
        $audits = DB::table('audit_logs')->count();

        // Each held row is one the decision reads to decide readiness but never writes, so a decision that
        // read it without a lock would answer here instead of waiting and endorse a placement it never saw.
        foreach (['curriculum_courses' => $entry->id, 'course_revisions' => $revision->id] as $table => $id) {
            $holder = DB::connection(self::HOLDER);
            $holder->beginTransaction();
            $holder->table($table)->where('id', $id)->lockForUpdate()->first();
            DB::statement("set lock_timeout = '500ms'");

            try {
                try {
                    $approval->change($plan, CurriculumDecision::Review, CurriculumStatus::Draft, $actor);
                    $this->fail("The decision answered while another connection held the {$table} row.");
                } catch (QueryException $error) {
                    $this->assertStringContainsString('canceling statement due to lock timeout', $error->getMessage());
                }
            } finally {
                $holder->rollBack();
                DB::statement('set lock_timeout = 0');
            }

            $this->assertSame(CurriculumStatus::Draft, $plan->refresh()->status);
            $this->assertSame($audits, DB::table('audit_logs')->count());
        }

        $approval->change($plan, CurriculumDecision::Review, CurriculumStatus::Draft, $actor);

        $this->assertSame(CurriculumStatus::Reviewed, $plan->refresh()->status);
        $this->assertDatabaseHas('audit_logs', [
            'subject_key' => 'curricula:'.$plan->id,
            'action' => 'curriculum.pathway.reviewed',
            'actor_id' => $actor->id,
        ]);
    }
}
