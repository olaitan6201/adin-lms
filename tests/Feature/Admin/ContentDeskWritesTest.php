<?php

namespace Tests\Feature\Admin;

use App\Enums\Assessment\ItemKind;
use App\Enums\Assessment\RoundingRule;
use App\Enums\ContentAuditAction;
use App\Enums\Learning\LessonActivityType;
use App\Models\AssessmentItem;
use App\Models\CurriculumCourse;
use App\Models\Examination;
use App\Models\Gradebook;
use App\Models\GradingPolicy;
use App\Models\Module;
use App\Models\Offering;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\AcademicAccess;
use Tests\Support\BuildsContentDesk;
use Tests\TestCase;

final class ContentDeskWritesTest extends TestCase
{
    use AcademicAccess, BuildsContentDesk, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedContentDesk();
    }

    public function test_withdrawing_download_persists_and_audits_the_resource(): void
    {
        $this->academicUser();
        $this->assertTrue((bool) $this->material->download_allowed);

        $this->patch("/admin/content/{$this->offering->id}/materials/{$this->material->id}/access", [
            'download_allowed' => false,
        ])->assertRedirect("/admin/content/{$this->offering->id}");

        $this->assertFalse((bool) $this->material->fresh()->download_allowed);
        $this->assertDatabaseHas('audit_logs', [
            'action' => ContentAuditAction::AccessUpdated->value,
            'subject_key' => 'learning_materials:'.$this->material->id,
        ]);

        $this->patch("/admin/content/{$this->empty->id}/materials/{$this->material->id}/access", ['download_allowed' => true])
            ->assertNotFound();
        $this->patch("/admin/content/{$this->offering->id}/materials/{$this->material->id}/access", [])
            ->assertSessionHasErrors('download_allowed');
    }

    public function test_saving_a_lesson_persists_a_module_and_audits_it(): void
    {
        $this->academicUser();
        $this->assertSame(0, Module::where('offering_id', $this->empty->id)->count());

        $this->post("/admin/content/{$this->empty->id}/lessons", [
            'title' => 'Week one seminar',
            'published' => true,
            'position' => 1,
        ])->assertRedirect("/admin/content/{$this->empty->id}");

        $saved = Module::where('offering_id', $this->empty->id)->where('position', 1)->firstOrFail();
        $this->assertSame('Week one seminar', $saved->title);
        $this->assertDatabaseHas('audit_logs', [
            'action' => ContentAuditAction::LessonSaved->value,
            'subject_key' => 'modules:'.$saved->id,
        ]);

        $this->post("/admin/content/{$this->empty->id}/lessons/{$saved->id}", [
            'title' => 'Week one seminar edited',
            'published' => false,
            'position' => 1,
        ])->assertRedirect("/admin/content/{$this->empty->id}");
        $this->assertSame('draft:chapter', $saved->fresh()->kind);
    }

    public function test_a_saved_lesson_records_its_activity_type_and_length_and_links_only_this_offerings_quizzes(): void
    {
        $this->academicUser();
        $quiz = $this->quizFor($this->empty);
        $foreign = Offering::factory()->create(['curriculum_course_id' => CurriculumCourse::factory()]);
        $foreignQuiz = $this->quizFor($foreign);

        $body = "Read this.\n\n"
            ."[Week quiz](/courses/{$this->empty->id}/learning#item-{$quiz->id})\n\n"
            ."[Other quiz](/courses/{$foreign->id}/learning#item-{$foreignQuiz->id})";

        $this->post("/admin/content/{$this->empty->id}/lessons", [
            'title' => 'Week one seminar',
            'published' => true,
            'position' => 1,
            'activity_type' => 'seminar',
            'duration_minutes' => 45,
            'body' => $body,
        ])->assertSessionHasNoErrors()->assertRedirect("/admin/content/{$this->empty->id}");

        $saved = Module::where('offering_id', $this->empty->id)->where('position', 1)->firstOrFail();
        $this->assertSame(LessonActivityType::Seminar, $saved->activity_type);
        $this->assertSame(45, $saved->duration_minutes);
        $this->assertDatabaseHas('module_quizzes', ['module_id' => $saved->id, 'assessment_item_id' => $quiz->id]);
        $this->assertDatabaseMissing('module_quizzes', ['assessment_item_id' => $foreignQuiz->id]);

        $this->post("/admin/content/{$this->empty->id}/lessons/{$saved->id}", [
            'title' => 'Week one seminar',
            'published' => true,
            'position' => 1,
            'duration_minutes' => 0,
        ])->assertSessionHasErrors('duration_minutes');
        $this->assertSame(45, $saved->fresh()->duration_minutes);
    }

    private function quizFor(Offering $offering): AssessmentItem
    {
        $policy = GradingPolicy::forceCreate([
            'name' => "Quiz policy {$offering->id}",
            'version' => 1,
            'rounding_rule' => RoundingRule::HalfUp,
        ]);
        $book = Gradebook::forceCreate(['offering_id' => $offering->id, 'policy_id' => $policy->id]);
        $item = AssessmentItem::forceCreate([
            'gradebook_id' => $book->id,
            'title' => 'Week quiz',
            'kind' => ItemKind::Exam,
            'weight_percent' => '10',
            'maximum_score' => '10',
            'rubric' => null,
        ]);
        Examination::forceCreate([
            'item_id' => $item->id,
            'opens_at' => now()->subMinute(),
            'closes_at' => now()->addHour(),
            'duration_seconds' => 600,
            'max_attempts' => 1,
            'shuffle_options' => false,
        ]);

        return $item;
    }
}
