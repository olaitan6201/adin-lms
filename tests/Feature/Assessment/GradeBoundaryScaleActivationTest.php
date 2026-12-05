<?php

namespace Tests\Feature\Assessment;

use App\Models\Enrolment;
use App\Models\Gradebook;
use App\Models\GradeScaleVersion;
use Tests\Support\BuildsGradeScales;

/**
 * The scale the examination officer saves for an admission set is what a lecturer's activation
 * pins for that set's learners, what the setup preview reads, and editing a set's scale later
 * never rewrites a gradebook that is already in force.
 */
final class GradeBoundaryScaleActivationTest extends AssessmentCase
{
    use BuildsGradeScales;

    public function test_a_new_gradebook_applies_the_saved_scale_version(): void
    {
        $this->saveScale($this->session->id, [
            ['minimum' => '0', 'grade' => 'F', 'points' => '0'],
            ['minimum' => '55', 'grade' => 'C', 'points' => '3'],
            ['minimum' => '75', 'grade' => 'A', 'points' => '5'],
        ]);

        $this->as($this->marker)->post($this->desk, $this->components())->assertSessionHasNoErrors();

        $book = Gradebook::firstOrFail();
        $this->assertSame(2, $book->policy->grade_scale_version);
        $this->assertSame([$this->set->id => 2], $book->policy->scale_versions);
        $this->assertSame(['A' => '75', 'C' => '55', 'F' => '0'], $this->storedBands($book->policy_id));
        $this->assertSame(['A' => '5', 'C' => '3', 'F' => '0'], $this->storedPoints($book->policy_id));
    }

    public function test_the_setup_preview_reads_each_admission_sets_saved_scale(): void
    {
        $this->saveScale($this->session->id, [
            ['minimum' => '0', 'grade' => 'F', 'points' => '0'],
            ['minimum' => '75', 'grade' => 'A', 'points' => '5'],
        ]);

        $props = $this->as($this->marker)
            ->get("/lecturer/gradebook/{$this->offering->id}")
            ->assertOk()
            ->inertiaProps();

        $this->assertSame([], $props['setup']['blockers']);
        $this->assertSame($this->set->id, $props['setup']['sets'][0]['id']);
        $this->assertSame(2, $props['setup']['sets'][0]['version']);
        $this->assertSame(
            ['A' => '75 - 100', 'F' => '0 - 74'],
            array_column($props['setup']['sets'][0]['bands'], 'range', 'grade'),
        );
    }

    public function test_a_mixed_roster_pins_each_learners_own_set_scale(): void
    {
        $second = $this->admissionSet('2025', '2025 intake');
        $other = Enrolment::factory()->create(['offering_id' => $this->offering->id]);
        $this->placeInSet($other, $second, $this->officer);
        $this->saveScale($this->sessionOf($second)->id, [
            ['minimum' => '0', 'grade' => 'F', 'points' => '0'],
            ['minimum' => '60', 'grade' => 'B', 'points' => '4'],
        ]);

        $this->as($this->marker)->post($this->desk, $this->components())->assertSessionHasNoErrors();

        $book = Gradebook::firstOrFail();
        $this->assertEquals([$this->set->id => 1, $second->id => 1], $book->policy->scale_versions);
        $this->assertSame(
            ['A' => '70', 'B' => '60', 'C' => '50', 'D' => '45', 'E' => '40', 'F' => '0'],
            $this->storedBands($book->policy_id, $this->set->id),
        );
        $this->assertSame(['B' => '60', 'F' => '0'], $this->storedBands($book->policy_id, $second->id));
    }

    public function test_a_learner_without_a_placement_blocks_activation(): void
    {
        Enrolment::factory()->create(['offering_id' => $this->offering->id]);

        $this->as($this->marker)->post($this->desk, $this->components())->assertSessionHasErrors('set');

        $this->assertSame(0, Gradebook::count());
    }

    public function test_a_set_without_a_saved_scale_blocks_activation(): void
    {
        $second = $this->admissionSet('2025', '2025 intake');
        $other = Enrolment::factory()->create(['offering_id' => $this->offering->id]);
        $this->placeInSet($other, $second, $this->officer);

        $this->as($this->marker)->post($this->desk, $this->components())
            ->assertSessionHasErrors(['set' => 'Save grade boundaries for '.$this->sessionOf($second)->label.' before setting the gradebook.']);

        $this->assertSame(0, Gradebook::count());
    }

    public function test_saving_a_scale_does_not_rewrite_a_gradebook_already_in_force(): void
    {
        $this->as($this->marker)->post($this->desk, $this->components())->assertSessionHasNoErrors();
        $book = Gradebook::firstOrFail();
        $before = $this->storedBands($book->policy_id);

        $this->saveScale($this->session->id, [
            ['minimum' => '0', 'grade' => 'F', 'points' => '0'],
            ['minimum' => '75', 'grade' => 'A', 'points' => '5'],
        ]);

        $this->assertSame($before, $this->storedBands($book->policy_id));
        $this->assertSame('70', $before['A']);
        $this->assertSame(1, $book->policy->grade_scale_version);
        $this->assertSame(
            ['A' => '5', 'B' => '4', 'C' => '3', 'D' => '2', 'E' => '1', 'F' => '0'],
            $this->storedPoints($book->policy_id),
        );
    }

    public function test_a_later_scale_version_keeps_the_version_the_gradebook_applied(): void
    {
        $this->saveScale($this->session->id, [
            ['minimum' => '0', 'grade' => 'F', 'points' => '0'],
            ['minimum' => '75', 'grade' => 'A', 'points' => '5'],
        ]);

        $this->as($this->marker)->post($this->desk, $this->components())->assertSessionHasNoErrors();
        $book = Gradebook::firstOrFail();

        $this->saveScale($this->session->id, [
            ['minimum' => '0', 'grade' => 'F', 'points' => '0'],
            ['minimum' => '80', 'grade' => 'A', 'points' => '4'],
        ]);

        $this->assertSame(3, GradeScaleVersion::max('version'));
        $this->assertSame(2, $book->policy->grade_scale_version);
        $this->assertSame(['A' => '75', 'F' => '0'], $this->storedBands($book->policy_id));
        $this->assertSame(['A' => '5', 'F' => '0'], $this->storedPoints($book->policy_id));
    }

    public function test_a_lecturer_cannot_write_grade_boundaries_through_activation(): void
    {
        $this->as($this->marker)->post($this->desk, $this->components() + ['boundaries' => [
            ['minimum' => '0', 'grade' => 'F', 'points' => '0'],
            ['minimum' => '10', 'grade' => 'A', 'points' => '99'],
        ]])->assertSessionHasNoErrors();

        $book = Gradebook::firstOrFail();
        $this->assertSame(
            ['A' => '70', 'B' => '60', 'C' => '50', 'D' => '45', 'E' => '40', 'F' => '0'],
            $this->storedBands($book->policy_id),
        );
        $this->assertSame(
            ['A' => '5', 'B' => '4', 'C' => '3', 'D' => '2', 'E' => '1', 'F' => '0'],
            $this->storedPoints($book->policy_id),
        );
    }
}
