<?php

namespace Tests\Feature\Assessment;

use App\Models\EnrolmentAcademicContext;
use App\Models\Gradebook;
use App\Models\OfferingCurriculumCourse;
use App\Services\Assessment\GradeBoundaryScale;

/**
 * Which set a learner is graded on, and where the lecturer reads it: the placement the platform
 * recorded for the enrolment wins, otherwise the highest accepted update number is current even
 * when it is backdated, and the policy tab lists the bands of every pinned set.
 */
final class AdmissionSetResolutionTest extends AssessmentCase
{
    public function test_a_backdated_correction_supersedes_the_update_it_replaced(): void
    {
        $later = $this->admissionSet('2027', '2027 intake');
        $original = $this->placeInSet($this->member, $this->set, $this->officer);
        $this->placeInSet($this->member, $later, $this->officer, 2, $original->effective_on->subMonthNoOverflow()->toDateString());
        app(GradeBoundaryScale::class)->saveSet($this->officer, $this->sessionOf($later), [
            ['minimum' => '0', 'grade' => 'F', 'points' => '0'],
            ['minimum' => '80', 'grade' => 'A', 'points' => '5'],
        ]);

        $this->as($this->marker)->post($this->desk, $this->components())->assertSessionHasNoErrors();

        $book = Gradebook::firstOrFail();
        $this->assertSame([$later->id => 1], $book->policy->scale_versions);
        $this->assertSame(1, $book->policy->grade_scale_version);
    }

    public function test_the_placement_recorded_for_the_enrolment_wins(): void
    {
        $pinned = $this->placeInSet($this->member, $this->set, $this->officer);
        $later = $this->admissionSet('2027', '2027 intake');
        $this->placeInSet($this->member, $later, $this->officer, 2);
        $link = OfferingCurriculumCourse::forceCreate([
            'offering_id' => $this->offering->id,
            'curriculum_course_id' => $this->offering->curriculum_course_id,
            'linked_by' => $this->officer->id,
            'confirmation_note' => 'Matched the taught revision to the approved curriculum.',
            'confirmed_at' => now(),
        ]);
        EnrolmentAcademicContext::forceCreate([
            'enrolment_id' => $this->member->id,
            'offering_id' => $this->offering->id,
            'offering_curriculum_course_id' => $link->id,
            'placement_acceptance_id' => $pinned->acceptance()->sole()->id,
            'linked_by' => $this->officer->id,
        ]);

        $this->as($this->marker)->post($this->desk, $this->components())->assertSessionHasNoErrors();

        $book = Gradebook::firstOrFail();
        $this->assertSame([$this->set->id => 1], $book->policy->scale_versions);
    }

    public function test_the_lecturer_policy_lists_each_sets_bands(): void
    {
        $scale = app(GradeBoundaryScale::class);
        $saved = $scale->saveSet($this->officer, $this->sessionOf($this->set), [
            ['minimum' => '0', 'grade' => 'F', 'points' => '0'],
            ['minimum' => '75', 'grade' => 'A', 'points' => '5'],
        ]);

        $this->as($this->marker)->post($this->desk, $this->components())->assertSessionHasNoErrors();

        $props = $this->as($this->marker)
            ->get("/lecturer/gradebook/{$this->offering->id}")
            ->assertOk()
            ->inertiaProps();

        $this->assertSame([], $props['policy']['boundaries']);
        $this->assertSame($this->set->id, $props['policy']['sets'][0]['id']);
        $this->assertSame((int) $saved->version, $props['policy']['sets'][0]['version']);
        $this->assertSame(
            ['A' => '75 - 100', 'F' => '0 - 74'],
            array_column($props['policy']['sets'][0]['bands'], 'range', 'grade'),
        );
    }
}
