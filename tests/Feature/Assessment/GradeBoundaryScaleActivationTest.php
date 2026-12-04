<?php

namespace Tests\Feature\Assessment;

use App\Models\Gradebook;
use App\Models\GradeBoundary;
use App\Models\GradeScaleVersion;
use App\Services\Assessment\DeskPoints;

/**
 * The institution scale version the examination officer saves is what a lecturer's activation
 * applies, what the setup preview reads, and editing the scale later never rewrites a gradebook
 * that is already in force.
 */
final class GradeBoundaryScaleActivationTest extends AssessmentCase
{
    public function test_a_new_gradebook_applies_the_saved_scale_version(): void
    {
        $this->saveScale([
            ['minimum' => '0', 'grade' => 'F', 'points' => '0'],
            ['minimum' => '55', 'grade' => 'C', 'points' => '3'],
            ['minimum' => '75', 'grade' => 'A', 'points' => '5'],
        ]);

        $this->as($this->marker)->post($this->desk, $this->components())->assertSessionHasNoErrors();

        $book = Gradebook::firstOrFail();
        $this->assertSame(1, $book->policy->grade_scale_version);
        $this->assertSame(
            ['A' => '75', 'C' => '55', 'F' => '0'],
            $this->storedBands($book->policy_id),
        );
        $this->assertSame(
            ['A' => '5', 'C' => '3', 'F' => '0'],
            $this->storedPoints($book->policy_id),
        );
    }

    public function test_the_setup_preview_reads_the_saved_scale(): void
    {
        $this->saveScale([
            ['minimum' => '0', 'grade' => 'F', 'points' => '0'],
            ['minimum' => '55', 'grade' => 'C', 'points' => '3'],
            ['minimum' => '75', 'grade' => 'A', 'points' => '5'],
        ]);

        $props = $this->as($this->marker)
            ->get("/lecturer/gradebook/{$this->offering->id}")
            ->assertOk()
            ->inertiaProps();

        $this->assertSame(
            ['A' => '75 - 100', 'C' => '55 - 74', 'F' => '0 - 54'],
            array_column($props['setup']['boundaries'], 'range', 'grade'),
        );
        $this->assertSame(
            ['A' => '5', 'C' => '3', 'F' => '0'],
            array_column($props['setup']['boundaries'], 'points', 'grade'),
        );
    }

    public function test_saving_a_scale_does_not_rewrite_a_gradebook_already_in_force(): void
    {
        $this->as($this->marker)->post($this->desk, $this->components())->assertSessionHasNoErrors();
        $book = Gradebook::firstOrFail();
        $before = $this->storedBands($book->policy_id);

        $this->saveScale([
            ['minimum' => '0', 'grade' => 'F', 'points' => '0'],
            ['minimum' => '75', 'grade' => 'A', 'points' => '5'],
        ]);

        $this->assertSame($before, $this->storedBands($book->policy_id));
        $this->assertSame('70', $before['A']);
        $this->assertNull($book->policy->grade_scale_version);
        $this->assertSame(
            ['A' => '5', 'B' => '4', 'C' => '3', 'D' => '2', 'E' => '1', 'F' => '0'],
            $this->storedPoints($book->policy_id),
        );
    }

    public function test_a_later_scale_version_keeps_the_version_the_gradebook_applied(): void
    {
        $this->saveScale([
            ['minimum' => '0', 'grade' => 'F', 'points' => '0'],
            ['minimum' => '75', 'grade' => 'A', 'points' => '5'],
        ]);

        $this->as($this->marker)->post($this->desk, $this->components())->assertSessionHasNoErrors();
        $book = Gradebook::firstOrFail();

        $this->saveScale([
            ['minimum' => '0', 'grade' => 'F', 'points' => '0'],
            ['minimum' => '80', 'grade' => 'A', 'points' => '4'],
        ]);

        $this->assertSame(2, GradeScaleVersion::max('version'));
        $this->assertSame(1, $book->policy->grade_scale_version);
        $this->assertSame(['A' => '75', 'F' => '0'], $this->storedBands($book->policy_id));
        $this->assertSame(['A' => '5', 'F' => '0'], $this->storedPoints($book->policy_id));
    }

    /** @param list<array{minimum: string, grade: string, points: string}> $boundaries */
    private function saveScale(array $boundaries): void
    {
        $this->as($this->officer)
            ->put('/admin/grade-boundaries', ['boundaries' => $boundaries])
            ->assertSessionHasNoErrors();
    }

    /** @return array<string, string> */
    private function storedBands(string $policyId): array
    {
        return GradeBoundary::where('policy_id', $policyId)
            ->orderByDesc('minimum_percent')
            ->get()
            ->mapWithKeys(fn (GradeBoundary $band): array => [
                $band->grade => DeskPoints::show((string) $band->minimum_percent),
            ])
            ->all();
    }

    /** @return array<string, string> */
    private function storedPoints(string $policyId): array
    {
        return GradeBoundary::where('policy_id', $policyId)
            ->orderByDesc('minimum_percent')
            ->get()
            ->mapWithKeys(fn (GradeBoundary $band): array => [
                $band->grade => DeskPoints::show($band->points === null ? null : (string) $band->points),
            ])
            ->all();
    }

    /** @return array{components: list<array<string, mixed>>} */
    private function components(): array
    {
        return ['components' => [[
            'key' => 'exam',
            'weight' => '100',
            'items' => [['title' => 'Final', 'maximum' => '40']],
        ]]];
    }
}
