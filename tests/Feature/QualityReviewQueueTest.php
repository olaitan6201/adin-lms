<?php

namespace Tests\Feature;

use App\Enums\CurriculumStatus;
use App\Models\AuditLog;
use App\Models\Course;
use App\Models\CourseRevision;
use App\Models\Curriculum;
use App\Models\Programme;
use App\Models\User;
use App\Services\Quality\QualityReviewQueue;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\AcademicAccess;
use Tests\Support\BuildsCoreCompatibilityGraph;
use Tests\TestCase;

class QualityReviewQueueTest extends TestCase
{
    use AcademicAccess, BuildsCoreCompatibilityGraph, RefreshDatabase;

    public function test_revision_candidates_are_limited_after_the_latest_review_ordering(): void
    {
        $actor = $this->academicUser('super_admin');
        foreach (range(1, 12) as $n) {
            $revision = CourseRevision::factory()->reviewed()->create(['course_id' => Course::factory()->create(['code' => sprintf('R%02d', $n)])->id]);
            AuditLog::forceCreate(['actor_id' => $actor->id, 'subject_key' => AuditLog::subject($revision),
                'action' => 'course_revision.reviewed', 'occurred_at' => now()->subMinutes(13 - $n)]);
        }
        $queue = app(QualityReviewQueue::class)->rows($actor);
        $this->assertCount(10, $queue);
        $this->assertSame('R12', $queue[0]['programme']);
        $this->assertSame('R03', $queue[9]['programme']);
        $this->assertStringContainsString('revision='.$revision->id, $queue[0]['href']);
    }

    public function test_plan_candidates_include_pathways_and_are_ordered_before_the_limit(): void
    {
        $actor = $this->academicUser('super_admin');
        foreach (range(1, 11) as $n) {
            $plan = Curriculum::factory()->create(['programme_id' => Programme::factory()->create(['name' => sprintf('Programme %02d', $n)])->id, 'status' => 'reviewed']);
            AuditLog::forceCreate(['actor_id' => $actor->id, 'subject_key' => AuditLog::subject($plan),
                'action' => 'curriculum.pathway.reviewed', 'occurred_at' => now()->subMinutes(20 - $n)]);
        }
        $pathway = $this->pathwayVersion(CurriculumStatus::Reviewed);
        AuditLog::forceCreate(['actor_id' => $actor->id, 'subject_key' => AuditLog::subject($pathway),
            'action' => 'curriculum.pathway.reviewed', 'occurred_at' => now()]);
        $queue = app(QualityReviewQueue::class)->rows($actor);
        $this->assertCount(10, $queue);
        $this->assertSame(route('admin.academic-core', ['section' => 'versions', 'version' => $pathway->id], false), $queue[0]['href']);
        $this->assertSame('Programme 11', $queue[1]['programme']);
        $this->assertSame('Programme 03', $queue[9]['programme']);
    }

    public function test_an_unaudited_review_uses_the_record_time_without_inventing_an_actor(): void
    {
        $actor = $this->academicUser('super_admin');
        $revision = CourseRevision::factory()->reviewed()->create(['updated_at' => now()->subDays(3)]);
        $queue = app(QualityReviewQueue::class)->rows($actor);
        $this->assertSame('Not recorded', $queue[0]['submittedBy']);
        $this->assertSame(now()->subDays(3)->format('d M Y'), $queue[0]['submitted']);
        $this->assertStringContainsString('revision='.$revision->id, $queue[0]['href']);
    }

    public function test_equal_review_times_have_stable_subject_order_and_latest_actor(): void
    {
        $this->freezeTime();
        $actor = $this->academicUser('super_admin');
        $first = CourseRevision::factory()->reviewed()->create();
        $second = CourseRevision::factory()->reviewed()->create();
        $earlier = User::factory()->create();
        AuditLog::forceCreate(['actor_id' => $earlier->id, 'subject_key' => AuditLog::subject($first),
            'action' => 'course_revision.reviewed', 'occurred_at' => now()->subDay()]);
        foreach ([$second, $first] as $revision) {
            AuditLog::forceCreate(['actor_id' => $actor->id, 'subject_key' => AuditLog::subject($revision),
                'action' => 'course_revision.reviewed', 'occurred_at' => now()]);
        }
        $this->assertSame(app(QualityReviewQueue::class)->rows($actor), app(QualityReviewQueue::class)->rows($actor));
        $queue = app(QualityReviewQueue::class)->rows($actor);
        $this->assertStringContainsString('revision='.$first->id, $queue[0]['href']);
        $this->assertSame($actor->full_name, $queue[0]['submittedBy']);
    }
}
