<?php

namespace App\Services\Assessment;

use App\Enums\Assessment\AssessmentEvent;
use App\Models\AssessmentItem;
use App\Models\Assignment;
use App\Models\AssignmentReference;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;

class ConfigureAssignment
{
    public function __construct(
        private PrivateScripts $files,
        private ScoreLedger $ledger,
    ) {}

    public function run(AssessmentItem $item, array $data, ?UploadedFile $reference, ?User $actor = null): Assignment
    {
        return DB::transaction(function () use ($actor, $data, $item, $reference): Assignment {
            AssessmentItem::lockForUpdate()->findOrFail($item->id);
            abort_if(Assignment::where('item_id', $item->id)->exists(), 409);
            if (isset($data['title'])) {
                $item->forceFill(['title' => $data['title']])->save();
            }
            $assignment = Assignment::forceCreate([
                'item_id' => $item->id,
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
            ]);
            if ($reference) {
                AssignmentReference::forceCreate([
                    'assignment_id' => $assignment->id,
                    'file_id' => $this->files->store($reference)->id,
                ]);
            }
            if ($actor !== null) {
                $this->ledger->audit(AssessmentEvent::AssignmentConfigured, $assignment, $actor->id, [
                    'item' => $item->id,
                    'title' => $item->title,
                ]);
            }

            return $assignment;
        });
    }
}
