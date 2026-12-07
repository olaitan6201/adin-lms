<?php

namespace Tests\Support;

use Illuminate\Support\Facades\DB;

/**
 * The learner's course player reads: the desk URL it shares with the authoring surface, a released lesson
 * on it, and the quiz link that turns a lesson into an activity.
 * Use inside a class that extends Tests\Feature\Student\StudentOverviewCase, which supplies the demo
 * campus, the clock and the record()/offeringId() readers.
 */
trait BuildsCoursePlayer
{
    protected function course(): string
    {
        return $this->offeringId('DEMO-CSC101-2026-1');
    }

    protected function desk(?string $lesson = null): string
    {
        $url = route('learning.index', $this->course());

        return $lesson === null ? $url : $url.'?lesson='.$lesson;
    }

    protected function pageComponent(string $url): string
    {
        return (string) $this->get($url)->assertOk()->viewData('page')['component'];
    }

    /** @return array<string, mixed> */
    protected function player(?string $lesson = null): array
    {
        return $this->data($this->desk($lesson))['player'];
    }

    /** @param array<string, mixed> $extra */
    protected function lesson(string $offering, int $position, string $title, string $kind, array $extra = []): string
    {
        return $this->record('modules', ['offering_id' => $offering, 'position' => $position, 'title' => $title,
            'kind' => $kind, 'body' => 'Fixture lesson'] + $extra);
    }

    /** Bind a released assessment item to the lesson being read, the way the authoring desk does. */
    protected function link(string $lesson, string $item): void
    {
        $assessment = DB::table('assessment_items')->where('title', $item)->value('id');
        $this->record('module_quizzes', ['module_id' => $lesson, 'assessment_item_id' => (string) $assessment]);
    }
}
