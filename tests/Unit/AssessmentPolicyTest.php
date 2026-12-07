<?php

namespace Tests\Unit;

use App\Enums\Assessment\ItemKind;
use App\Services\Assessment\AssessmentPolicy;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class AssessmentPolicyTest extends TestCase
{
    public function test_rubric_keeps_exact_level_points_and_mints_definition_ids(): void
    {
        $rubric = AssessmentPolicy::rubric($this->essay(), ItemKind::Assignment);

        $this->assertSame('Evidence', $rubric['guide']);
        $this->assertCount(2, $rubric['criteria']);
        $this->assertSame('4', $rubric['criteria'][0]['levels'][1]['points']);
        $this->assertSame('6', $rubric['criteria'][1]['levels'][1]['points']);
        $this->assertNotSame($rubric['criteria'][0]['id'], $rubric['criteria'][0]['levels'][0]['id']);
        $this->assertNotSame(
            AssessmentPolicy::rubric($this->essay(), ItemKind::Assignment)['criteria'][0]['id'],
            $rubric['criteria'][0]['id'],
        );
    }

    public function test_an_assignment_without_criteria_keeps_only_the_guide(): void
    {
        $this->assertSame(
            ['guide' => 'Evidence'],
            AssessmentPolicy::rubric(['rubric' => 'Evidence', 'maximum' => '10'], ItemKind::Assignment),
        );
    }

    public function test_criterion_maxima_must_total_the_assignment_maximum(): void
    {
        $essay = $this->essay();
        $essay['criteria'][1]['levels'][1]['points'] = '5';

        $this->expectException(ValidationException::class);
        AssessmentPolicy::rubric($essay, ItemKind::Assignment);
    }

    public function test_only_assignments_can_have_scored_criteria(): void
    {
        $this->expectException(ValidationException::class);
        AssessmentPolicy::rubric($this->essay(), ItemKind::Manual);
    }

    /** @return array{rubric: string, maximum: string, criteria: list<array<string, mixed>>} */
    private function essay(): array
    {
        return [
            'rubric' => 'Evidence',
            'maximum' => '10',
            'criteria' => [
                ['title' => 'Argument', 'levels' => [
                    ['label' => 'Missing', 'points' => '0'],
                    ['label' => 'Complete', 'points' => '4'],
                ]],
                ['title' => 'Evidence', 'levels' => [
                    ['label' => 'Missing', 'points' => '0'],
                    ['label' => 'Complete', 'points' => '6'],
                ]],
            ],
        ];
    }
}
