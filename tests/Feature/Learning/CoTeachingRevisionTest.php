<?php

namespace Tests\Feature\Learning;

use App\Models\ClassSession;
use App\Models\Lecturer;
use App\Models\Module;
use App\Models\TeachingAllocation;
use App\Models\User;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Page;

/**
 * Every lecturer allocated to an offering may edit the same lesson and the same class, so a save carries the
 * revision it was read from. A stale save is refused and names the person whose write it would have covered,
 * and the row keeps their title, their revision and their author instead of being half-applied.
 */
class CoTeachingRevisionTest extends LearningTestCase
{
    private User $coTeacher;

    protected function setUp(): void
    {
        parent::setUp();
        $this->coTeacher = $this->allocate('Amina Bello');
    }

    public function test_allocated_lecturers_take_turns_on_one_lesson_and_the_revision_follows_them(): void
    {
        $lesson = Module::whereOfferingId($this->offering->id)->sole();
        $this->assertSame(1, $lesson->revision);
        $this->assertNull($lesson->updated_by);

        $this->saveLesson($this->coTeacher, $lesson)->assertSessionHasNoErrors();
        $lesson = $lesson->fresh();
        $this->assertSame(2, $lesson->revision);
        $this->assertSame($this->coTeacher->id, $lesson->updated_by);
        $this->assertSame('Amina rewrite', $lesson->title);

        $this->saveLesson($this->teacher, $lesson, ['title' => 'Lead rewrite'])->assertSessionHasNoErrors();
        $lesson = $lesson->fresh();
        $this->assertSame(3, $lesson->revision);
        $this->assertSame($this->teacher->id, $lesson->updated_by);
        $this->assertSame('Lead rewrite', $lesson->title);
    }

    public function test_a_stale_lesson_save_is_refused_and_names_the_lecturer_it_would_have_hidden(): void
    {
        $lesson = Module::whereOfferingId($this->offering->id)->sole();
        $this->saveLesson($this->coTeacher, $lesson)->assertSessionHasNoErrors();
        $winner = $lesson->fresh();

        $this->saveLesson($this->teacher, $winner, [
            'expected_revision' => 1,
            'title' => 'Demo rewrite',
        ])->assertSessionHasErrors([
            'expected_revision' => 'Amina Bello changed this lesson while you were editing. Reload to see their version before saving.',
        ]);
        $this->assertDatabaseHas('modules', [
            'id' => $lesson->id,
            'title' => 'Amina rewrite',
            'body' => 'Notes the co-teacher wrote.',
            'revision' => 2,
            'updated_by' => $this->coTeacher->id,
        ]);
    }

    public function test_the_notice_falls_back_when_no_earlier_editor_is_recorded(): void
    {
        $lesson = Module::whereOfferingId($this->offering->id)->sole();

        $this->saveLesson($this->teacher, $lesson, ['expected_revision' => 4])
            ->assertSessionHasErrors([
                'expected_revision' => 'Someone else changed this lesson while you were editing. Reload to see the saved version before saving again.',
            ]);
        $this->assertDatabaseHas('modules', [
            'id' => $lesson->id,
            'title' => $lesson->title,
            'revision' => 1,
            'updated_by' => null,
        ]);
    }

    public function test_a_first_lesson_opens_the_count_at_one_and_the_desk_carries_it_back(): void
    {
        $this->actingAs($this->coTeacher)->post($this->base.'/lessons', [
            'title' => 'Fresh lesson', 'position' => 2, 'published' => 1, 'body' => 'Written once.',
        ])->assertSessionHasNoErrors();
        $created = Module::whereTitle('Fresh lesson')->sole();
        $this->assertSame(1, $created->revision);
        $this->assertSame($this->coTeacher->id, $created->updated_by);

        $this->actingAs($this->teacher)->get($this->base)->assertInertia(fn (Page $page) => $page
            ->where('lessons.1.revision', 1)
            ->where('lessons.1.last_edited_by', 'Amina Bello'));
        $this->actingAs($this->learner)->get($this->play)->assertInertia(fn (Page $page) => $page
            ->where('lessons.1.title', 'Fresh lesson')
            ->missing('lessons.1.revision'));
    }

    public function test_a_stale_class_save_is_refused_while_the_winner_moves_the_session_on(): void
    {
        $session = $this->schedule('Joint tutorial');
        $this->assertSame(1, $session->revision);
        $this->assertSame($this->teacher->id, $session->updated_by);

        $this->saveSession($this->coTeacher, $session, ['title' => 'Tutorial with Amina'])
            ->assertSessionHasNoErrors();
        $winner = $session->fresh();
        $this->assertSame(2, $winner->revision);
        $this->assertSame($this->coTeacher->id, $winner->updated_by);

        $this->saveSession($this->teacher, $winner, ['expected_revision' => 1, 'title' => 'Demo tutorial'])
            ->assertSessionHasErrors([
                'expected_revision' => 'Amina Bello changed this session while you were editing. Reload to see their version before saving.',
            ]);
        $this->assertDatabaseHas('classes', [
            'id' => $session->id,
            'title' => 'Tutorial with Amina',
            'revision' => 2,
            'updated_by' => $this->coTeacher->id,
        ]);

        $this->saveSession($this->teacher, $winner)->assertSessionHasNoErrors();
        $this->assertSame(3, $session->fresh()->revision);
    }

    public function test_the_classroom_desk_is_handed_the_token_and_the_editor_it_must_show(): void
    {
        $session = $this->schedule('Clinic');
        $this->saveSession($this->coTeacher, $session)->assertSessionHasNoErrors();

        $this->actingAs($this->teacher)->get(route('learning.classes', $this->offering))
            ->assertInertia(fn (Page $page) => $page
                ->where('sessions.0.id', $session->id)
                ->where('sessions.0.revision', 2)
                ->where('sessions.0.last_edited_by', 'Amina Bello'));
        $this->actingAs($this->learner)->get(route('learning.classes', $this->offering))
            ->assertInertia(fn (Page $page) => $page->missing('sessions.0.revision'));
    }

    /**
     * @param  array<string, mixed>  $changes
     */
    private function saveLesson(User $lecturer, Module $lesson, array $changes = []): TestResponse
    {
        return $this->actingAs($lecturer)->post($this->base.'/lessons/'.$lesson->id, array_merge([
            'title' => 'Amina rewrite',
            'position' => $lesson->position,
            'published' => 1,
            'body' => 'Notes the co-teacher wrote.',
            'expected_revision' => $lesson->revision,
        ], $changes));
    }

    /**
     * @param  array<string, mixed>  $changes
     */
    private function saveSession(User $lecturer, ClassSession $session, array $changes = []): TestResponse
    {
        return $this->actingAs($lecturer)->post($this->base.'/classes/'.$session->id, array_merge([
            'title' => $session->title,
            'status' => $session->status->value,
            'starts_at' => $session->starts_at->toIso8601String(),
            'ends_at' => $session->ends_at->toIso8601String(),
            'expected_revision' => $session->revision,
        ], $changes));
    }

    /** A second lecturer on the same offering, as an allocation edit would create one. */
    private function allocate(string $name): User
    {
        $account = User::factory()->create(['full_name' => $name]);
        $lecturer = Lecturer::factory()->create(['user_id' => $account->id]);
        TeachingAllocation::factory()->create([
            'lecturer_id' => $lecturer->id,
            'offering_id' => $this->offering->id,
        ]);

        return $account;
    }
}
