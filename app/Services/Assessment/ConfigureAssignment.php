<?php

namespace App\Services\Assessment;

use App\Enums\Assessment\AssessmentEvent;
use App\Enums\Assessment\ItemKind;
use App\Models\AssessmentComponent;
use App\Models\AssessmentItem;
use App\Models\Assignment;
use App\Models\AssignmentReference;
use App\Models\Gradebook;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ConfigureAssignment
{
    public function __construct(
        private PrivateScripts $files,
        private ScoreLedger $ledger,
    ) {}

    /**
     * The creation door both assignment desks open: an unconfigured assignment item on the course's
     * gradebook, carrying only the title and maximum the person setting it chose. It is filed under the
     * assignments component and that component's percentage is re-shared at once, so the weight the
     * sheet shows is right before the settings form ever runs.
     */
    public function create(Gradebook $book, string $title, string $maximum): AssessmentItem
    {
        return DB::transaction(function () use ($book, $maximum, $title): AssessmentItem {
            $item = AssessmentItem::forceCreate([
                'gradebook_id' => $book->id,
                'kind' => ItemKind::Assignment,
                'title' => $title,
                'weight_percent' => '0',
                'maximum_score' => $maximum,
                'rubric' => ['guide' => ''],
            ]);
            $this->weight($item);

            return $item;
        });
    }

    public function run(AssessmentItem $item, array $data, ?UploadedFile $reference, ?User $actor = null): Assignment
    {
        return DB::transaction(function () use ($actor, $data, $item, $reference): Assignment {
            AssessmentItem::lockForUpdate()->findOrFail($item->id);
            abort_if(Assignment::where('item_id', $item->id)->exists(), 409);
            $item->forceFill([
                'title' => $data['title'] ?? $item->title,
                'rubric' => AssessmentPolicy::rubric($data + ['maximum' => (string) $item->maximum_score], $item->kind),
            ])->save();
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
            $this->weight($item);

            return $assignment;
        });
    }

    /**
     * Filing the assignment under the course's assignments component and re-sharing that component's
     * percentage across every assignment it now covers. A component whose marks are already recorded
     * keeps its shares: re-splitting would move the weight behind a mark the lecturer has given.
     */
    private function weight(AssessmentItem $item): void
    {
        $preset = ComponentPresets::find('assignment');
        $component = $preset === null ? null : AssessmentComponent::query()
            ->where('gradebook_id', $item->gradebook_id)
            ->where('title', $preset['title'])
            ->first();
        if ($component === null) {
            return;
        }

        $marked = AssessmentItem::where('component_id', $component->id)
            ->where('id', '<>', $item->id)
            ->whereExists(fn ($query) => $query->selectRaw('1')
                ->from('assessment_scores')
                ->whereColumn('assessment_scores.item_id', 'assessment_items.id'))
            ->exists();
        if ($marked) {
            throw ValidationException::withMessages([
                'title' => 'This assignment cannot join a component whose assignments are already marked.',
            ]);
        }

        $item->forceFill(['component_id' => $component->id])->save();
        ComponentWeights::split($component->gradebook, $component);
    }
}
