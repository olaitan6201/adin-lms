<?php

namespace Tests\Feature\Admin;

use App\Enums\Assessment\GradeScaleAction;
use App\Models\AuditLog;
use App\Models\SystemConfiguration;
use App\Services\Assessment\GradeBoundaryScale;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Feature\Assessment\AssessmentCase;

/**
 * The examination officer's institution scale: the page that reads it, the save every later
 * gradebook activation applies, and the refusals that keep a malformed scale out of storage.
 */
final class GradeBoundaryScaleDeskTest extends AssessmentCase
{
    public function test_the_officer_reads_the_default_scale_and_the_editor_payload(): void
    {
        $this->as($this->officer)->get('/admin/grade-boundaries')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Admin/GradeBoundaries')
                ->where('endpoint', '/admin/grade-boundaries')
                ->has('boundaries', 6)
                ->where('boundaries.0.minimum', '70')
                ->where('boundaries.0.grade', 'A')
                ->where('boundaries.0.points', '5')
                ->where('bands.0.range', '70 - 100')
                ->where('bands.0.points', '5'));
    }

    public function test_a_scale_saved_before_points_existed_keeps_its_positional_points(): void
    {
        SystemConfiguration::forceCreate([
            'key' => GradeBoundaryScale::KEY,
            'value' => ['boundaries' => [
                ['minimum' => '70', 'grade' => 'A'],
                ['minimum' => '0', 'grade' => 'F'],
            ]],
            'updated_by' => $this->officer->id,
        ]);

        $this->as($this->officer)->get('/admin/grade-boundaries')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->has('boundaries', 2)
                ->where('boundaries.0.points', '1')
                ->where('boundaries.1.points', '0'));
    }

    public function test_a_lecturer_is_refused_the_scale(): void
    {
        $this->as($this->marker)->get('/admin/grade-boundaries')->assertForbidden();
        $this->as($this->marker)->put('/admin/grade-boundaries', [
            'boundaries' => [['minimum' => '0', 'grade' => 'F', 'points' => '0']],
        ])->assertForbidden();

        $this->assertSame(0, SystemConfiguration::where('key', GradeBoundaryScale::KEY)->count());
    }

    public function test_saving_persists_the_scale_highest_first_and_audits_the_change(): void
    {
        $this->as($this->officer)->put('/admin/grade-boundaries', ['boundaries' => [
            ['minimum' => '0', 'grade' => 'F', 'points' => '0'],
            ['minimum' => '80', 'grade' => 'A', 'points' => '5'],
            ['minimum' => '65', 'grade' => 'B', 'points' => '3'],
        ]])
            ->assertRedirect('/admin/grade-boundaries')
            ->assertSessionHas('grade_scale_receipt', 'Grade boundaries saved.')
            ->assertSessionHasNoErrors();

        $saved = SystemConfiguration::where('key', GradeBoundaryScale::KEY)->sole();
        $this->assertSame(['A', 'B', 'F'], array_column($saved->value['boundaries'], 'grade'));
        $this->assertSame(['80', '65', '0'], array_column($saved->value['boundaries'], 'minimum'));
        $this->assertSame(['5', '3', '0'], array_column($saved->value['boundaries'], 'points'));
        $this->assertSame($this->officer->id, $saved->updated_by);

        $audit = AuditLog::where('action', GradeScaleAction::Saved->value)->sole();
        $this->assertSame($this->officer->id, $audit->actor_id);
        $this->assertSame(GradeBoundaryScale::KEY, $audit->subject_key);
        $this->assertSame(['A', 'B', 'F'], array_column($audit->details['after'], 'grade'));
        $this->assertSame(['5', '3', '0'], array_column($audit->details['after'], 'points'));
    }

    public function test_a_malformed_scale_is_refused_without_storing_anything(): void
    {
        $cases = [
            'no zero' => [['minimum' => '40', 'grade' => 'E', 'points' => '1']],
            'duplicate minimum' => [
                ['minimum' => '0', 'grade' => 'F', 'points' => '0'],
                ['minimum' => '0', 'grade' => 'A', 'points' => '5'],
            ],
            'duplicate grade' => [
                ['minimum' => '0', 'grade' => 'F', 'points' => '0'],
                ['minimum' => '70', 'grade' => 'F', 'points' => '5'],
            ],
            'above one hundred' => [
                ['minimum' => '0', 'grade' => 'F', 'points' => '0'],
                ['minimum' => '120', 'grade' => 'A', 'points' => '5'],
            ],
            'missing points' => [
                ['minimum' => '0', 'grade' => 'F', 'points' => '0'],
                ['minimum' => '70', 'grade' => 'A'],
            ],
            'negative points' => [
                ['minimum' => '0', 'grade' => 'F', 'points' => '-1'],
            ],
        ];

        foreach ($cases as $name => $boundaries) {
            $this->as($this->officer)->put('/admin/grade-boundaries', ['boundaries' => $boundaries])
                ->assertSessionHasErrors();
            $this->assertSame(0, SystemConfiguration::where('key', GradeBoundaryScale::KEY)->count(), $name);
        }
    }
}
