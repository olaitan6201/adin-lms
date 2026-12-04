<?php

namespace Tests\Feature\Assessment;

use App\Models\Gradebook;
use App\Models\GradingPolicy;

class LecturerGradebookAuthorityTest extends AssessmentCase
{
    public function test_a_lecturer_cannot_submit_the_officer_owned_scale(): void
    {
        $this->as($this->marker)->post($this->desk, $this->flatPolicy())->assertForbidden();

        $this->assertSame(0, Gradebook::count());
        $this->assertSame(0, GradingPolicy::count());
    }

    public function test_an_empty_component_key_cannot_unlock_the_officer_scale(): void
    {
        foreach ([null, '', []] as $components) {
            $this->as($this->marker)
                ->post($this->desk, $this->flatPolicy() + ['components' => $components])
                ->assertForbidden();
        }

        $this->assertSame(0, Gradebook::count());
        $this->assertSame(0, GradingPolicy::count());
    }

    public function test_an_examination_officer_may_still_submit_the_scale(): void
    {
        $this->as($this->officer)->post($this->desk, $this->flatPolicy())->assertSessionHasNoErrors()->assertRedirect();

        $this->assertSame(1, Gradebook::count());
        $this->assertSame(1, GradingPolicy::count());
    }

    /** @return array<string, mixed> */
    private function flatPolicy(): array
    {
        return [
            'rounding' => 'half_up',
            'boundaries' => [['minimum' => '0', 'grade' => 'F'], ['minimum' => '70', 'grade' => 'A']],
            'items' => [['title' => 'Final', 'kind' => 'exam', 'weight' => '100', 'maximum' => '40']],
        ];
    }
}
