<?php

namespace Tests\Feature\Assessment;

use App\Models\AssessmentItem;
use App\Models\Grade;
use Brick\Math\BigDecimal;
use Inertia\Testing\AssertableInertia as Page;

/**
 * The private evidence an examination officer reads before deciding a result: the frozen component marks
 * with the criterion feedback they carry, the boundary scale in the order a band is read from, the result
 * fields the decision form keys off, and the trail of decisions in the order they happened.
 */
final class ModerationEvidenceScreenTest extends ScoredAssignmentCase
{
    public function test_the_evidence_screen_reads_the_frozen_result_to_an_officer(): void
    {
        ['item' => $item, 'version' => $version, 'rubric' => $rubric] = $this->scoredAssignment();
        $this->as($this->marker)->post("/submission-versions/$version->id/marks", [
            'reason' => 'Rubric applied',
            'selections' => $this->selections($rubric),
        ])->assertRedirect();
        $this->post("/gradebooks/$item->gradebook_id/compute/{$this->member->id}")->assertRedirect();
        $grade = Grade::sole();

        $screen = $this->as($this->officer)->get("/grades/$grade->id/evidence")
            ->assertOk()
            ->assertHeaderContains('Cache-Control', 'no-store')
            ->assertHeaderContains('Cache-Control', 'private')
            ->assertInertia(fn (Page $p) => $p->component('Assessments/Moderation')
                ->where('gradebook', '/admin/gradebook?offering='.$this->offering->id)
                ->where('learner', $this->member->student->matric_number)
                ->where('grade.id', $grade->id)
                ->where('grade.revision', 1)
                ->where('grade.grade', 'B')
                ->where('grade.moderation_status', 'pending')
                ->whereNull('grade.published_at')
                ->where('superseded', false)
                ->where('policy.rounding_rule', 'half_up')
                ->where('inputs.0.item', 'Evidence essay')
                ->where('inputs.0.score_revision', 1)
                ->has('inputs.0.criteria', 2)
                ->where('history.0.action', 'grade.calculated')
                ->where('history.0.actor', $this->marker->full_name)
                ->whereNull('history.0.reason'))
            ->inertiaProps();

        $this->assertTrue(BigDecimal::of((string) $screen['grade']['total_percent'])->isEqualTo('60'));
        $this->assertSame(
            [['Argument', 'Complete', 'Clear claim.'], ['Evidence', 'Partial', 'Add one more source.']],
            array_map(
                fn (array $criterion): array => [$criterion['criterion_title'], $criterion['level_label'], $criterion['feedback']],
                $screen['inputs'][0]['criteria'],
            ),
        );
        $this->assertSame(
            ['A', 'B', 'C', 'D', 'E', 'F'],
            array_column($screen['boundaries'], 'grade'),
        );
        $this->assertSame(['minimum_percent', 'grade'], array_keys($screen['boundaries'][0]));
    }

    public function test_a_replaced_revision_says_so_and_keeps_the_decision_it_received(): void
    {
        $this->setupItems(['manual']);
        $item = AssessmentItem::sole();
        $score = "/assessment-items/$item->id/score";
        $compute = "/gradebooks/$item->gradebook_id/compute/{$this->member->id}";
        $this->as($this->marker)->post($score, [
            'enrolment' => $this->member->id, 'points' => '8', 'reason' => 'Verified answer',
        ])->assertRedirect();
        $this->post($compute)->assertRedirect();
        $first = Grade::sole();
        $this->as($this->officer)->post("/grades/$first->id/review", [
            'decision' => 'correct',
            'reason' => 'Re-mark against the guide',
        ])->assertRedirect();
        $this->as($this->marker)->post($score, [
            'enrolment' => $this->member->id, 'points' => '4', 'reason' => 'Corrected after review',
        ])->assertRedirect();
        $this->post($compute)->assertRedirect();
        $revised = Grade::where('revision', 2)->sole();

        $old = $this->as($this->officer)->get("/grades/$first->id/evidence")
            ->assertOk()
            ->assertInertia(fn (Page $p) => $p->component('Assessments/Moderation')
                ->where('superseded', true)
                ->where('grade.id', $first->id)
                ->where('grade.moderation_status', 'correction_requested')
                ->has('history', 2)
                ->where('history.0.action', 'grade.calculated')
                ->where('history.1.action', 'grade.correct')
                ->where('history.1.actor', $this->officer->full_name)
                ->where('history.1.reason', 'Re-mark against the guide'))
            ->inertiaProps();
        $this->assertTrue(BigDecimal::of((string) $old['inputs'][0]['points'])->isEqualTo('8'));

        $this->as($this->officer)->get("/grades/$revised->id/evidence")->assertInertia(fn (Page $p) => $p
            ->where('superseded', false)
            ->where('grade.revision', 2)
            ->where('grade.moderation_status', 'pending')
            ->where('inputs.0.reason', 'Corrected after review'));
    }
}
