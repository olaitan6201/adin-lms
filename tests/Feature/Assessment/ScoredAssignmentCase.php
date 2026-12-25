<?php

namespace Tests\Feature\Assessment;

use App\Enums\Assessment\RoundingRule;
use App\Models\AssessmentItem;
use App\Models\Assignment;
use App\Models\GroupMember;
use App\Models\StudyGroup;
use App\Models\SubmissionVersion;

abstract class ScoredAssignmentCase extends AssessmentCase
{
    /** @return array{item:AssessmentItem,assignment:Assignment,version:SubmissionVersion,rubric:array} */
    protected function scoredAssignment(
        bool $groupWork = false,
        ?StudyGroup $group = null,
        RoundingRule $rounding = RoundingRule::HalfUp,
    ): array {
        $row = $this->scoredItem();
        $this->makeBook([$row], $rounding);
        $item = AssessmentItem::firstOrFail();
        $this->as($this->marker)->post("/assessment-items/$item->id/assignment", [
            'instructions' => 'Explain the evidence for your argument.',
            'opens_at' => now()->subHour(),
            'due_at' => now()->addHour(),
            'closes_at' => now()->addDay(),
            'formats' => ['txt'],
            'max_bytes' => 1000,
            'editable' => 1,
            'group_work' => $groupWork ? 1 : 0,
            'rubric' => $row['guide'] ?? '',
            'criteria' => $row['criteria'],
        ])->assertSessionHasNoErrors()->assertRedirect();
        $item->refresh();
        $assignment = Assignment::firstOrFail();
        if ($groupWork) {
            abort_if($group === null, 500, 'Group work requires a study group.');
            GroupMember::unguarded(fn () => GroupMember::firstOrCreate([
                'group_id' => $group->id,
                'enrolment_id' => $this->member->id,
            ]));
        }

        $this->as($this->member->student->user)->post("/assignments/$assignment->id", [
            'body' => 'My argument and supporting evidence.',
            'group_id' => $groupWork ? $group?->id : null,
        ])->assertSessionHasNoErrors()->assertRedirect();
        $version = SubmissionVersion::firstOrFail();

        return [
            'item' => $item,
            'assignment' => $assignment,
            'version' => $version,
            'rubric' => $item->rubric,
        ];
    }

    /** @return array{title: string, kind: string, guide: string, maximum: string, criteria: list<array<string, mixed>>} */
    protected function scoredItem(): array
    {
        return [
            'title' => 'Evidence essay',
            'kind' => 'assignment',
            'guide' => 'Mark the claim and the sources behind it.',
            'maximum' => '10',
            'criteria' => [
                ['title' => 'Argument', 'description' => 'State a clear claim.', 'levels' => [
                    ['label' => 'Missing', 'points' => '0', 'description' => 'No claim.'],
                    ['label' => 'Complete', 'points' => '4', 'description' => 'Clear claim.'],
                ]],
                ['title' => 'Evidence', 'description' => 'Support the claim.', 'levels' => [
                    ['label' => 'Missing', 'points' => '0', 'description' => 'No evidence.'],
                    ['label' => 'Partial', 'points' => '2', 'description' => 'Some evidence.'],
                    ['label' => 'Complete', 'points' => '6', 'description' => 'Strong evidence.'],
                ]],
            ],
        ];
    }

    /** @return list<array{criterion:string,level:string,feedback?:string}> */
    protected function selections(array $rubric, int $argument = 1, int $evidence = 1): array
    {
        return [
            [
                'criterion' => $rubric['criteria'][0]['id'],
                'level' => $rubric['criteria'][0]['levels'][$argument]['id'],
                'feedback' => 'Clear claim.',
            ],
            [
                'criterion' => $rubric['criteria'][1]['id'],
                'level' => $rubric['criteria'][1]['levels'][$evidence]['id'],
                'feedback' => 'Add one more source.',
            ],
        ];
    }
}
