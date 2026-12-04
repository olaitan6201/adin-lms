<?php

namespace App\Services\Assessment;

use App\Enums\Assessment\AssessmentEvent;
use App\Models\AssessmentItem;
use App\Models\Assignment;
use App\Models\User;
use Illuminate\Support\Facades\DB;

final class ReviseAssignment
{
    public function __construct(private ScoreLedger $ledger) {}

    public function run(Assignment $assignment, array $data, User $actor): void
    {
        DB::transaction(function () use ($actor, $assignment, $data): void {
            $locked = Assignment::lockForUpdate()->findOrFail($assignment->id);
            $item = AssessmentItem::lockForUpdate()->findOrFail($locked->item_id);
            $before = [
                'title' => $item->title,
                'opens_at' => $locked->opens_at->toIso8601String(),
                'due_at' => $locked->due_at->toIso8601String(),
                'closes_at' => $locked->closes_at->toIso8601String(),
                'formats' => $locked->accepted_formats,
            ];
            $item->forceFill(['title' => $data['title']])->save();
            $locked->forceFill([
                'instructions' => $data['instructions'],
                'opens_at' => $data['opens_at'],
                'due_at' => $data['due_at'],
                'closes_at' => $data['closes_at'],
                'max_bytes' => $data['max_bytes'],
                'accepted_formats' => $data['formats'],
                'editable' => (bool) ($data['editable'] ?? false),
                'group_work' => (bool) ($data['group_work'] ?? false),
                'issue_receipt' => (bool) ($data['issue_receipt'] ?? true),
                'return_marked_script' => (bool) ($data['return_marked_script'] ?? true),
                'allow_comment_thread' => (bool) ($data['allow_comment_thread'] ?? true),
                'show_rubric_before_submission' => (bool) ($data['show_rubric_before_submission'] ?? false),
                'late_policy' => [
                    'allow' => (bool) ($data['allow_late'] ?? false),
                    'penalty_percent' => (bool) ($data['allow_late'] ?? false) ? (int) $data['late_penalty'] : 0,
                ],
            ])->save();
            $this->ledger->audit(AssessmentEvent::AssignmentRevised, $locked, $actor->id, [
                'before' => $before,
                'after' => [
                    'title' => $item->title,
                    'opens_at' => $locked->opens_at->toIso8601String(),
                    'due_at' => $locked->due_at->toIso8601String(),
                    'closes_at' => $locked->closes_at->toIso8601String(),
                    'formats' => $locked->accepted_formats,
                ],
            ]);
        });
    }
}
