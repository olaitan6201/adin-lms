<?php

namespace Tests\Feature\Admin;

use App\Enums\Assessment\GradeScaleAction;
use App\Models\AuditLog;
use App\Models\GradeScaleVersion;
use App\Services\Assessment\GradeBoundaryScale;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Feature\Assessment\AssessmentCase;

/**
 * The examination officer's institution scale: the page that reads it, the immutable versions
 * every save creates, and the refusals that keep a malformed scale out of storage.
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
                ->where('version', null)
                ->has('boundaries', 6)
                ->where('boundaries.0.minimum', '70')
                ->where('boundaries.0.grade', 'A')
                ->where('boundaries.0.points', '5')
                ->where('bands.0.range', '70 - 100')
                ->where('bands.0.points', '5'));
    }

    public function test_a_scale_version_saved_before_points_existed_keeps_its_positional_points(): void
    {
        GradeScaleVersion::forceCreate([
            'version' => 1,
            'boundaries' => [
                ['minimum' => '70', 'grade' => 'A'],
                ['minimum' => '0', 'grade' => 'F'],
            ],
            'created_by' => $this->officer->id,
        ]);

        $this->as($this->officer)->get('/admin/grade-boundaries')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('version', 1)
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

        $this->assertSame(0, GradeScaleVersion::count());
    }

    public function test_saving_creates_the_first_version_highest_first_and_audits_the_change(): void
    {
        $this->as($this->officer)->put('/admin/grade-boundaries', ['boundaries' => [
            ['minimum' => '0', 'grade' => 'F', 'points' => '0'],
            ['minimum' => '80', 'grade' => 'A', 'points' => '5'],
            ['minimum' => '65', 'grade' => 'B', 'points' => '3'],
        ]])
            ->assertRedirect('/admin/grade-boundaries')
            ->assertSessionHas('grade_scale_receipt', 'Grade boundaries saved as version 1.')
            ->assertSessionHasNoErrors();

        $saved = GradeScaleVersion::sole();
        $this->assertSame(1, $saved->version);
        $this->assertNull($saved->supersedes_id);
        $this->assertSame($this->officer->id, $saved->created_by);
        $this->assertSame(['A', 'B', 'F'], array_column($saved->boundaries, 'grade'));
        $this->assertSame(['80', '65', '0'], array_column($saved->boundaries, 'minimum'));
        $this->assertSame(['5', '3', '0'], array_column($saved->boundaries, 'points'));

        $audit = AuditLog::where('action', GradeScaleAction::Saved->value)->sole();
        $this->assertSame($this->officer->id, $audit->actor_id);
        $this->assertSame(GradeBoundaryScale::AUDIT_SUBJECT, $audit->subject_key);
        $this->assertSame(1, $audit->details['version']);
        $this->assertSame(['A', 'B', 'F'], array_column($audit->details['after'], 'grade'));
        $this->assertSame(['5', '3', '0'], array_column($audit->details['after'], 'points'));
    }

    public function test_a_second_save_supersedes_the_first_without_rewriting_it(): void
    {
        $this->as($this->officer)->put('/admin/grade-boundaries', ['boundaries' => [
            ['minimum' => '0', 'grade' => 'F', 'points' => '0'],
            ['minimum' => '70', 'grade' => 'A', 'points' => '5'],
        ]])->assertSessionHasNoErrors();

        $first = GradeScaleVersion::sole();

        $this->as($this->officer)->put('/admin/grade-boundaries', ['boundaries' => [
            ['minimum' => '0', 'grade' => 'F', 'points' => '0'],
            ['minimum' => '75', 'grade' => 'A', 'points' => '4'],
        ]])
            ->assertSessionHas('grade_scale_receipt', 'Grade boundaries saved as version 2.')
            ->assertSessionHasNoErrors();

        $second = GradeScaleVersion::where('version', 2)->sole();
        $this->assertSame($first->id, $second->supersedes_id);
        $this->assertSame(['75', '0'], array_column($second->boundaries, 'minimum'));

        $first->refresh();
        $this->assertSame(['70', '0'], array_column($first->boundaries, 'minimum'));
        $this->assertSame(['5', '0'], array_column($first->boundaries, 'points'));
    }

    public function test_a_malformed_scale_is_refused_without_storing_a_version(): void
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
            $this->assertSame(0, GradeScaleVersion::count(), $name);
        }
    }
}
