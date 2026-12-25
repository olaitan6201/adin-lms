<?php

namespace Tests\Feature\Learning;

use App\Enums\Learning\LessonKind;
use App\Models\Module;
use Inertia\Testing\AssertableInertia as Page;
use Tests\Support\AcademicAccess;
use Tests\Support\AuthorsCourseContent;

/**
 * One lecturer authoring a course end to end: the overview, a chapter, a topic under it and the weekly
 * seminar, in the order a student is meant to read them.
 *
 * Every lesson is a module whose kind is the only thing that makes it an overview or a weekly, so a desk that
 * offers the choice and a server that stores something else loses the author's plan without a word. The order
 * is the other half of that plan: a register a person arranged by hand has to reach the learner arranged.
 */
class ContentAuthoringJourneyTest extends LearningTestCase
{
    use AcademicAccess, AuthorsCourseContent;

    public function test_each_lesson_kind_the_desk_offers_is_the_kind_that_gets_stored(): void
    {
        $this->actingAs($this->teacher);

        $overview = $this->draft('Course overview', 2, LessonKind::Overview);
        $chapter = $this->draft('Tracing an algorithm', 4, LessonKind::Chapter);
        $topic = $this->draft('Big-O notation', 6, LessonKind::Topic, prerequisite: $chapter->id);
        $weekly = $this->draft('Week three seminar', 8, LessonKind::Weekly);

        $this->assertSame('draft:overview', $overview->kind);
        $this->assertSame('draft:chapter', $chapter->kind);
        $this->assertSame('draft:topic', $topic->kind);
        $this->assertSame('draft:weekly', $weekly->kind);

        $this->post("{$this->base}/lessons", $this->lessonPayload(
            title: 'A kind the desk never offered',
            body: 'Try to publish a draft by naming its storage spelling.',
            position: 3,
            kind: 'draft:overview',
        ))->assertSessionHasErrors('kind');
        $this->assertDatabaseMissing('modules', ['title' => 'A kind the desk never offered']);

        $this->publish($overview);
        $this->publish($topic);
        $this->assertSame('overview', $overview->fresh()->kind, 'Publishing an overview rewrote it as another kind of lesson.');
        $this->assertSame('topic', $topic->fresh()->kind);

        $this->get($this->base)->assertInertia(fn (Page $page) => $page
            ->where('lessons.1.kind', 'overview')
            ->where('lessons.1.published', true)
            ->where('lessons.2.kind', 'chapter')
            ->where('lessons.2.published', false)
            ->where('lessons.3.kind', 'topic')
            ->where('lessons.4.kind', 'weekly')
            ->where('lessons.4.published', false));

        $this->actingAs($this->learner)
            ->get($this->play)
            ->assertInertia(fn (Page $page) => $page
                ->has('lessons', 3)
                ->where('lessons.1.title', 'Course overview')
                ->where('lessons.1.kind', 'overview')
                ->where('lessons.2.title', 'Big-O notation')
                ->where('lessons.2.kind', 'topic'));
    }

    public function test_the_library_desk_reads_the_kinds_the_lecturer_authored_back_in_order(): void
    {
        $this->actingAs($this->teacher);
        $this->publish($this->draft('Course overview', 2, LessonKind::Overview));
        $this->publish($this->draft('Tracing an algorithm', 4, LessonKind::Chapter));
        $this->publish($this->draft('Big-O notation', 6, LessonKind::Topic));
        $this->publish($this->draft('Week three seminar', 8, LessonKind::Weekly));

        $this->academicUser();
        $this->get("/admin/content/{$this->offering->id}")->assertOk()->assertInertia(fn (Page $page) => $page
            ->where('counts.lessons', 5)
            ->where('modules.1.kind', 'overview')
            ->where('modules.2.kind', 'chapter')
            ->where('modules.3.kind', 'topic')
            ->where('modules.4.kind', 'weekly')
            ->where('modules.4.order', 8)
            ->where('counts.published', 5));
    }

    public function test_the_register_order_and_the_weekly_window_are_what_the_learner_reads(): void
    {
        $this->actingAs($this->teacher);
        $overview = $this->draft('Course overview', 2, LessonKind::Overview);
        $chapter = $this->draft('Tracing an algorithm', 4, LessonKind::Chapter);
        $topic = $this->draft('Big-O notation', 6, LessonKind::Topic, prerequisite: $chapter->id);
        $opens = now()->subDays(6)->setTime(9, 0);
        $closes = now()->addDay()->setTime(17, 0);
        $weekly = $this->draft('Week three seminar', 8, LessonKind::Weekly, extra: [
            'activity_type' => 'seminar',
            'duration_minutes' => 60,
            'opens_at' => $opens->toIso8601String(),
            'closes_at' => $closes->toIso8601String(),
        ]);

        $this->assertSame($opens->utc()->format('Y-m-d H:i:s'), $weekly->opens_at->setTimezone('UTC')->format('Y-m-d H:i:s'));
        $this->assertSame($closes->utc()->format('Y-m-d H:i:s'), $weekly->closes_at->setTimezone('UTC')->format('Y-m-d H:i:s'));
        $this->assertSame(60, $weekly->duration_minutes);
        $this->assertSame(LessonKind::Weekly->value, LessonKind::authored($weekly->kind));

        $this->move($topic, 3)->assertSessionHasErrors('prerequisite_id');
        $this->assertSame(6, $topic->fresh()->position, 'A topic was dragged past the chapter it requires.');
        $this->post("{$this->base}/lessons/{$weekly->id}", $this->lessonPayload(
            title: $weekly->title,
            body: (string) $weekly->body,
            position: $weekly->position,
            kind: LessonKind::Weekly->value,
            extra: ['opens_at' => $opens->toIso8601String(), 'closes_at' => $opens->clone()->subDay()->toIso8601String()],
        ))->assertSessionHasErrors('closes_at');
        $this->assertSame($closes->utc()->format('Y-m-d H:i:s'), $weekly->fresh()->closes_at->setTimezone('UTC')->format('Y-m-d H:i:s'));

        $this->move($topic, 3, '')->assertSessionHasNoErrors();
        $topic->refresh();
        $this->assertSame([1, 2, 3, 4, 8], Module::where('offering_id', $this->offering->id)
            ->orderBy('position')
            ->pluck('position')
            ->all());

        foreach ([$overview, $chapter, $topic] as $lesson) {
            $this->publish($lesson);
        }
        $this->publish($weekly, [
            'opens_at' => $opens->toIso8601String(),
            'closes_at' => $closes->toIso8601String(),
        ]);

        $this->actingAs($this->learner)->get($this->play)->assertInertia(fn (Page $page) => $page
            ->has('lessons', 5)
            ->where('lessons.1.title', 'Course overview')
            ->where('lessons.2.title', 'Big-O notation')
            ->where('lessons.3.title', 'Tracing an algorithm')
            ->where('lessons.4.title', 'Week three seminar')
            ->where('lessons.4.kind', 'weekly')
            ->where('lessons.4.opens_at', fn (?string $moment): bool => str_starts_with((string) $moment, $opens->utc()->toDateString())));
    }
}
