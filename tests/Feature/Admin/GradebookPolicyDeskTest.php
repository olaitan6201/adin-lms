<?php

namespace Tests\Feature\Admin;

use App\Models\AssessmentItem;
use App\Models\Gradebook;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Feature\Assessment\AssessmentCase;

class GradebookPolicyDeskTest extends AssessmentCase
{
    public function test_officer_reads_the_editable_configuration_from_the_desk(): void
    {
        $this->as($this->officer)->post($this->desk, [
            'rounding' => 'half_up',
            'boundaries' => [['minimum' => '0', 'grade' => 'F'], ['minimum' => '75', 'grade' => 'A']],
            'items' => [$this->essay()],
        ])->assertSessionHasNoErrors()->assertRedirect();
        $item = AssessmentItem::sole();
        $policyId = Gradebook::where('offering_id', $this->offering->id)->firstOrFail()->policy_id;

        $this->as($this->officer)->get('/admin/gradebook?offering='.$this->offering->id)
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Admin/Gradebook')
                ->where('policy.configuration.id', $policyId)
                ->where('policy.configuration.rounding', 'half_up')
                ->where('policy.configuration.boundaries.0.minimum', '70')
                ->where('policy.configuration.boundaries.0.grade', 'A')
                ->has('policy.configuration.items', 1)
                ->where('policy.configuration.items.0.id', $item->id)
                ->where('policy.configuration.items.0.title', 'Essay')
                ->where('policy.configuration.items.0.kind', 'assignment')
                ->where('policy.configuration.items.0.weight', '100')
                ->where('policy.configuration.items.0.maximum', '10')
                ->where('policy.configuration.items.0.rubric', 'Cite sources')
                ->where('policy.configuration.items.0.criteria.0.title', 'Argument')
                ->where('policy.configuration.items.0.criteria.0.levels.1.label', 'Complete')
                ->where('policy.configuration.items.0.criteria.0.levels.1.points', '4')
                ->where('policy.configuration.items.0.criteria.0.levels.1.description', '')
                ->where('routes.activate', "/courses/{$this->offering->id}/assessments"));
    }

    public function test_officer_amends_the_policy_from_the_desk_configuration(): void
    {
        $this->setupItems(['manual', 'attendance']);
        $configuration = $this->configuration();
        $previous = Gradebook::where('offering_id', $this->offering->id)->firstOrFail()->policy_id;

        $items = [];
        foreach ($configuration['items'] as $index => $item) {
            $items[] = [
                'id' => $item['id'],
                'title' => $item['title'],
                'kind' => $item['kind'],
                'weight' => $index === 0 ? '60' : '40',
                'maximum' => $item['maximum'],
            ];
        }

        $this->as($this->officer)->post("/courses/{$this->offering->id}/assessments", [
            'rounding' => $configuration['rounding'],
            'boundaries' => $configuration['boundaries'],
            'items' => $items,
            'reason' => 'Rebalanced the continuous assessment weighting',
        ])->assertSessionHasNoErrors()->assertRedirect();

        $book = Gradebook::where('offering_id', $this->offering->id)->firstOrFail();
        $this->assertNotSame($previous, $book->policy_id);
        $this->assertSame(2, $book->policy->version);

        $updated = $this->configuration();
        $this->assertSame($book->policy_id, $updated['id']);
        $this->assertNotSame($previous, $updated['id']);
        $this->assertSame('60', $updated['items'][0]['weight']);
        $this->assertSame('40', $updated['items'][1]['weight']);
    }

    private function configuration(): array
    {
        return $this->as($this->officer)
            ->get('/admin/gradebook?offering='.$this->offering->id)
            ->assertOk()
            ->viewData('page')['props']['policy']['configuration'];
    }

    private function essay(): array
    {
        return [
            'title' => 'Essay',
            'kind' => 'assignment',
            'weight' => '100',
            'maximum' => '10',
            'rubric' => 'Cite sources',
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
