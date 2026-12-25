<?php

namespace Tests\Support;

use App\Enums\Assessment\ItemKind;
use App\Enums\Assessment\RoundingRule;
use App\Enums\Learning\LessonKind;
use App\Models\AssessmentItem;
use App\Models\Examination;
use App\Models\Gradebook;
use App\Models\GradingPolicy;
use App\Models\Module;
use App\Models\Offering;
use Illuminate\Testing\TestResponse;

/**
 * Authoring lessons through the lecturer's own desk: the save a desk form posts, and a quiz the manuscript
 * can link to.
 *
 * The payload carries every field the form holds because the door rewrites the whole lesson — a save that
 * leaves a field out clears it — so a helper that sent only the field under test would be testing a form
 * nobody uses.
 */
trait AuthorsCourseContent
{
    /** @param  array<string, mixed>  $extra */
    private function draft(
        string $title,
        int $position,
        LessonKind $kind,
        ?string $body = null,
        ?string $prerequisite = null,
        array $extra = [],
    ): Module {
        $this->post("{$this->base}/lessons", $this->lessonPayload(
            title: $title,
            body: $body ?? 'Read the introduction, then write down one question for the seminar.',
            position: $position,
            kind: $kind->value,
            prerequisite: $prerequisite,
            extra: $extra,
        ))->assertSessionHasNoErrors();

        return Module::whereOfferingId($this->offering->id)->whereTitle($title)->sole();
    }

    /** @param  array<string, mixed>  $extra */
    private function publish(Module $lesson, array $extra = []): void
    {
        $this->post("{$this->base}/lessons/{$lesson->id}", $this->lessonPayload(
            title: $lesson->title,
            body: (string) $lesson->body,
            position: $lesson->position,
            kind: LessonKind::authored($lesson->kind),
            published: true,
            extra: $extra,
        ))->assertSessionHasNoErrors();
    }

    /** Moves a lesson to a new position, or clears its prerequisite when given an empty reference. */
    private function move(Module $lesson, int $position, string $prerequisite = 'keep'): TestResponse
    {
        return $this->post("{$this->base}/lessons/{$lesson->id}", $this->lessonPayload(
            title: $lesson->title,
            body: (string) $lesson->body,
            position: $position,
            kind: LessonKind::authored($lesson->kind),
            published: ! LessonKind::isDraft($lesson->kind),
            extra: $prerequisite === 'keep' ? [] : ['prerequisite_id' => $prerequisite],
        ));
    }

    /**
     * @param  array<string, mixed>  $extra
     * @return array<string, mixed>
     */
    private function lessonPayload(
        string $title,
        string $body,
        int $position,
        string $kind,
        bool $published = false,
        ?string $prerequisite = null,
        array $extra = [],
    ): array {
        return array_filter(array_replace([
            'title' => $title,
            'body' => $body,
            'position' => $position,
            'kind' => $kind,
            'published' => $published,
            'prerequisite_id' => $prerequisite,
        ], $extra), fn (mixed $value): bool => $value !== null);
    }

    /** A quiz the offering's own gradebook publishes, ready to be linked from a manuscript. */
    private function quizFor(Offering $offering): AssessmentItem
    {
        $policy = GradingPolicy::forceCreate([
            'name' => "Authoring quiz {$offering->id}",
            'version' => 1,
            'rounding_rule' => RoundingRule::HalfUp,
        ]);
        $book = Gradebook::forceCreate(['offering_id' => $offering->id, 'policy_id' => $policy->id]);
        $item = AssessmentItem::forceCreate([
            'gradebook_id' => $book->id,
            'title' => 'Chapter quiz',
            'kind' => ItemKind::Exam,
            'weight_percent' => '10',
            'maximum_score' => '10',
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
