<?php

namespace Tests\Feature\Assessment;

use App\Models\Gradebook;
use App\Models\GradingPolicy;

/**
 * Only the lecturer who teaches the course stands behind the gradebook setup door, and only with the
 * components they own. A payload that carries anything else is refused before validation runs.
 */
class LecturerGradebookAuthorityTest extends AssessmentCase
{
    public function test_the_door_refuses_a_payload_that_is_not_the_lecturers_components(): void
    {
        $this->as($this->marker)->post($this->desk, $this->policyFields())->assertForbidden();

        $this->assertSame(0, Gradebook::count());
        $this->assertSame(0, GradingPolicy::count());
    }

    public function test_an_empty_component_list_does_not_unlock_the_door(): void
    {
        foreach ([null, '', []] as $components) {
            $this->as($this->marker)
                ->post($this->desk, ['components' => $components] + $this->policyFields())
                ->assertForbidden();
        }

        $this->assertSame(0, Gradebook::count());
        $this->assertSame(0, GradingPolicy::count());
    }

    public function test_an_examination_officer_has_no_gradebook_policy_door(): void
    {
        $this->as($this->officer)->post($this->desk, $this->components())->assertForbidden();
        $this->as($this->officer)->post($this->desk, $this->components() + $this->policyFields())->assertForbidden();

        $this->assertSame(0, Gradebook::count());
        $this->assertSame(0, GradingPolicy::count());
    }

    /** @return array<string, mixed> the policy fields no desk sends any more */
    private function policyFields(): array
    {
        return [
            'rounding' => 'half_up',
            'boundaries' => [['minimum' => '0', 'grade' => 'F'], ['minimum' => '70', 'grade' => 'A']],
            'items' => [['title' => 'Final', 'kind' => 'exam', 'weight' => '100', 'maximum' => '40']],
        ];
    }
}
