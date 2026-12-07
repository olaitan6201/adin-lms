<?php

namespace App\Services\Assessment;

use App\Enums\Assessment\AssessmentEvent;
use App\Models\AssessmentComponent;
use App\Models\AssessmentItem;
use App\Models\Gradebook;
use App\Models\GradingPolicy;
use App\Models\GradingPolicyItem;
use App\Models\Offering;
use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class ActivateGradebook
{
    public function __construct(
        private GradebookPolicyAccess $access,
        private ScoreLedger $ledger,
        private GradebookSetScales $setScales,
        private GradebookPolicyWriter $policies,
    ) {}

    public function run(Offering $offering, array $data, ?User $actor = null): void
    {
        $actor ??= Auth::user();
        DB::transaction(function () use ($actor, $data, $offering): void {
            $offering = Offering::lockForUpdate()->findOrFail($offering->id);
            $this->access->assertAllows(
                $actor,
                $offering,
                Gradebook::where('offering_id', $offering->id)->lockForUpdate()->first(),
            );
            $this->activate($offering, AssessmentPolicy::normalize($data, $this->setScales->forActivation($offering)), $actor);
        }, 3);
    }

    private function activate(Offering $offering, array $data, User $actor): void
    {
        $policy = $this->policies->write($offering, $data, $actor, 'Offering '.$offering->id);
        $book = Gradebook::forceCreate(['offering_id' => $offering->id, 'policy_id' => $policy->id]);
        $components = $this->createComponents($book, $data['components']);
        foreach ($data['items'] as $position => $row) {
            $item = $this->createItem($book, $row, $components[$row['component']['title']] ?? null);
            $this->snapshot($policy, $item, $row, $position);
        }

        $this->ledger->audit(AssessmentEvent::GradebookActivated, $book, $actor->id, [
            'policy_id' => $policy->id,
            'version' => $policy->version,
        ]);
    }

    /**
     * @param  list<array{title: string, weight: string}>  $components
     * @return array<string, string> component title to id
     */
    private function createComponents(Gradebook $book, array $components): array
    {
        $created = [];
        foreach ($components as $position => $row) {
            $component = AssessmentComponent::forceCreate([
                'gradebook_id' => $book->id,
                'title' => $row['title'],
                'weight_percent' => $row['weight'],
                'position' => $position,
            ]);
            $created[$row['title']] = $component->id;
        }

        return $created;
    }

    private function createItem(Gradebook $book, array $row, ?string $componentId = null): AssessmentItem
    {
        return AssessmentItem::forceCreate(
            ['gradebook_id' => $book->id, 'component_id' => $componentId] + $this->attributes($row),
        );
    }

    private function attributes(array $row): array
    {
        return [
            'title' => $row['title'],
            'kind' => $row['kind']->value,
            'weight_percent' => $row['weight_percent'],
            'maximum_score' => $row['maximum_score'],
            'rubric' => $row['rubric'],
        ];
    }

    private function snapshot(GradingPolicy $policy, AssessmentItem $item, array $row, int $position): void
    {
        GradingPolicyItem::forceCreate([
            'policy_id' => $policy->id,
            'assessment_item_id' => $item->id,
            'position' => $position,
        ] + $this->attributes($row));
    }
}
