<?php

namespace Tests\Feature\Assessment;

use App\Models\AssessmentItem;
use App\Models\Assignment;

/**
 * The rubric is part of the assignment record: the settings door writes the guide and the scored
 * criteria onto the item the desk opened, and it refuses criteria that do not add up to the maximum
 * that door recorded.
 */
class AssignmentRubricRecordingTest extends AssessmentCase
{
    public function test_the_settings_door_records_the_rubric_with_the_assignment(): void
    {
        $this->setupItems(['assignment']);
        $item = AssessmentItem::firstOrFail();
        $this->assertSame(['guide' => ''], $item->rubric);

        $this->as($this->marker)->post("/assessment-items/$item->id/assignment", $this->window() + [
            'instructions' => 'Explain the evidence for your argument.',
            'rubric' => 'Mark the claim and the sources behind it.',
            'criteria' => $this->criteria(),
        ])->assertSessionHasNoErrors();

        $item->refresh();
        $this->assertSame('Mark the claim and the sources behind it.', $item->rubric['guide']);
        $this->assertSame(['Argument' => '4', 'Evidence' => '6'], $this->criterionMaxima($item));
        $this->assertSame('The claim is defended', $item->rubric['criteria'][0]['levels'][1]['description']);
        $this->assertNotSame($item->rubric['criteria'][0]['id'], $item->rubric['criteria'][0]['levels'][0]['id']);
        $this->assertSame($item->id, Assignment::sole()->item_id);
    }

    public function test_criteria_that_do_not_total_the_maximum_leave_the_rubric_alone(): void
    {
        $this->setupItems(['assignment']);
        $item = AssessmentItem::firstOrFail();
        $short = $this->criteria();
        $short[0]['levels'][1]['points'] = '3';

        $this->as($this->marker)->post("/assessment-items/$item->id/assignment", $this->window() + [
            'instructions' => 'Explain the evidence for your argument.',
            'rubric' => 'Mark the claim and the sources behind it.',
            'criteria' => $short,
        ])->assertSessionHasErrors('criteria');

        $this->assertSame(0, Assignment::count());
        $this->assertSame(['guide' => ''], $item->refresh()->rubric);
    }

    /** @return array{opens_at: string, due_at: string, closes_at: string, formats: list<string>, max_bytes: int} */
    private function window(): array
    {
        return [
            'opens_at' => now()->subDay()->toDateTimeString(),
            'due_at' => now()->addDay()->toDateTimeString(),
            'closes_at' => now()->addDays(2)->toDateTimeString(),
            'formats' => ['pdf'],
            'max_bytes' => 20000,
        ];
    }

    /** @return list<array<string, mixed>> */
    private function criteria(): array
    {
        return [
            ['title' => 'Argument', 'description' => null, 'levels' => [
                ['label' => 'Missing', 'points' => '0', 'description' => null],
                ['label' => 'Complete', 'points' => '4', 'description' => 'The claim is defended'],
            ]],
            ['title' => 'Evidence', 'description' => null, 'levels' => [
                ['label' => 'Missing', 'points' => '0', 'description' => null],
                ['label' => 'Strong', 'points' => '6', 'description' => null],
            ]],
        ];
    }

    /** @return array<string, string> criterion title to the highest level points it offers */
    private function criterionMaxima(AssessmentItem $item): array
    {
        $maxima = [];
        foreach ($item->rubric['criteria'] as $criterion) {
            $highest = $criterion['levels'][count($criterion['levels']) - 1];
            $maxima[$criterion['title']] = $highest['points'];
        }

        return $maxima;
    }
}
