<?php

namespace Tests\Feature\Admin;

use App\Enums\Assessment\GradeScaleAction;
use App\Models\AuditLog;
use App\Models\Enrolment;
use App\Models\EntryCohort;
use App\Models\Gradebook;
use App\Models\GradeScaleVersion;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Feature\Assessment\AssessmentCase;
use Tests\Support\BuildsGradeScales;

/**
 * A set is configured once for every entry cohort admitted into it. A cohort only carries its own
 * scale when it is deliberately graded differently, and that override is what its learners pin.
 */
final class GradeBoundaryOverrideTest extends AssessmentCase
{
    use BuildsGradeScales;

    public function test_a_cohort_override_is_saved_against_its_set_and_can_be_removed(): void
    {
        $cohort = $this->extraCohort('2026-ACC', 'Accounting 100');

        $this->as($this->officer)->get('/admin/grade-boundaries?session='.$this->session->id)
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('cohorts.1.id', $cohort->id)
                ->where('cohorts.1.overridden', false)
                ->where('cohorts.1.version', null));

        $this->as($this->officer)->put('/admin/grade-boundaries', [
            'session' => $this->session->id,
            'cohort' => $cohort->id,
            'boundaries' => [
                ['minimum' => '0', 'grade' => 'F', 'points' => '0'],
                ['minimum' => '80', 'grade' => 'A', 'points' => '5'],
            ],
        ])
            ->assertRedirect('/admin/grade-boundaries?session='.$this->session->id.'&cohort='.$cohort->id)
            ->assertSessionHas('grade_scale_receipt', 'Grade boundaries for Accounting 100 saved as version 1.')
            ->assertSessionHasNoErrors();

        $override = GradeScaleVersion::where('entry_cohort_id', $cohort->id)->sole();
        $this->assertSame($this->session->id, $override->academic_session_id);
        $this->assertSame(['80', '0'], array_column($override->boundaries, 'minimum'));

        $this->as($this->officer)
            ->get('/admin/grade-boundaries?session='.$this->session->id.'&cohort='.$cohort->id)
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('scope', 'cohort')
                ->where('selectedCohort.id', $cohort->id)
                ->where('version', 1)
                ->where('cohorts.1.overridden', true)
                ->where('cohorts.1.version', 1));

        $this->as($this->officer)->put('/admin/grade-boundaries', [
            'session' => $this->session->id,
            'cohort' => $cohort->id,
            'action' => 'remove-override',
        ])
            ->assertRedirect('/admin/grade-boundaries?session='.$this->session->id)
            ->assertSessionHas('grade_scale_receipt', 'Grade boundaries for Accounting 100 now follow the 2026 intake set scale.');

        $this->assertSame(0, GradeScaleVersion::where('entry_cohort_id', $cohort->id)->count());
        $audit = AuditLog::where('action', GradeScaleAction::Removed->value)->latest('id')->firstOrFail();
        $this->assertSame($cohort->id, $audit->details['cohort']['id']);
    }

    public function test_a_cohort_outside_the_set_cannot_carry_its_override(): void
    {
        $cohort = $this->admissionSet('2025-ACC', 'Accounting 90');

        $this->as($this->officer)->put('/admin/grade-boundaries', [
            'session' => $this->session->id,
            'cohort' => $cohort->id,
            'boundaries' => [
                ['minimum' => '0', 'grade' => 'F', 'points' => '0'],
                ['minimum' => '80', 'grade' => 'A', 'points' => '5'],
            ],
        ])->assertSessionHasErrors('cohort');

        $this->assertSame(0, GradeScaleVersion::where('entry_cohort_id', $cohort->id)->count());
    }

    public function test_activation_pins_the_override_for_the_cohort_that_has_one(): void
    {
        $cohort = $this->extraCohort('2026-ACC', 'Accounting 100');
        $this->saveOverride($cohort, [
            ['minimum' => '0', 'grade' => 'F', 'points' => '0'],
            ['minimum' => '80', 'grade' => 'A', 'points' => '5'],
        ]);

        $this->as($this->marker)->post($this->desk, $this->components())->assertSessionHasNoErrors();

        $book = Gradebook::firstOrFail();
        $this->assertEquals([$this->set->id => 1, $cohort->id => 1], $book->policy->scale_versions);
        $this->assertSame(
            ['A' => '70', 'B' => '60', 'C' => '50', 'D' => '45', 'E' => '40', 'F' => '0'],
            $this->storedBands($book->policy_id, $this->set->id),
        );
        $this->assertSame(['A' => '80', 'F' => '0'], $this->storedBands($book->policy_id, $cohort->id));
    }

    public function test_a_removed_override_falls_back_to_the_set_scale_on_activation(): void
    {
        $cohort = $this->extraCohort('2026-ACC', 'Accounting 100');
        $this->saveOverride($cohort, [
            ['minimum' => '0', 'grade' => 'F', 'points' => '0'],
            ['minimum' => '80', 'grade' => 'A', 'points' => '5'],
        ]);

        $this->as($this->officer)->put('/admin/grade-boundaries', [
            'session' => $this->session->id,
            'cohort' => $cohort->id,
            'action' => 'remove-override',
        ])->assertSessionHasNoErrors();

        $this->as($this->marker)->post($this->desk, $this->components())->assertSessionHasNoErrors();

        $book = Gradebook::firstOrFail();
        $this->assertEquals([$this->set->id => 1, $cohort->id => 1], $book->policy->scale_versions);
        $this->assertSame(
            ['A' => '70', 'B' => '60', 'C' => '50', 'D' => '45', 'E' => '40', 'F' => '0'],
            $this->storedBands($book->policy_id, $cohort->id),
        );
    }

    private function extraCohort(string $code, string $label): EntryCohort
    {
        $cohort = $this->admissionSet($code, $label);
        $other = Enrolment::factory()->create(['offering_id' => $this->offering->id]);
        $this->placeInSet($other, $cohort, $this->officer, 1, null, $this->session);

        return $cohort;
    }

    /** @param list<array{minimum: string, grade: string, points: string}> $boundaries */
    private function saveOverride(EntryCohort $cohort, array $boundaries): void
    {
        $this->as($this->officer)->put('/admin/grade-boundaries', [
            'session' => $this->session->id,
            'cohort' => $cohort->id,
            'boundaries' => $boundaries,
        ])->assertSessionHasNoErrors()->assertRedirect();
    }
}
