<?php

namespace App\Services\Student;

use App\Models\User;
use App\Services\Insights\ReportRelease;
use App\Services\Learning\LessonAccess;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * The lesson reads behind the register: what is next in each course and what is still to do in one.
 */
final class StudentCoursesLessons
{
    private const COLUMNS = ['m.id', 'm.title', 'm.position', 'm.opens_at'];

    public function __construct(private readonly StudentOverviewCourses $courses) {}

    /**
     * The lowest lesson this learner may open and has not finished, one per course.
     *
     * @param  list<string>  $ids
     * @param  list<string>  $enrolmentIds
     * @return array<string, string>
     */
    public function next(User $user, array $ids, array $enrolmentIds): array
    {
        if ($ids === [] || $enrolmentIds === []) {
            return [];
        }

        $lessons = $this->courses->lessons($user, $ids)
            ->whereNotExists(function ($query) use ($enrolmentIds): void {
                $query->from('lesson_progress as lp')
                    ->whereColumn('lp.module_id', '=', 'm.id')
                    ->whereIn('lp.enrolment_id', $enrolmentIds)
                    ->whereNotNull('lp.completed_at');
            })
            ->orderBy('m.position')
            ->orderBy('m.id')
            ->get(['m.offering_id', 'm.title']);
        $next = [];

        foreach ($lessons as $lesson) {
            $next[$lesson->offering_id] ??= (string) $lesson->title;
        }

        return $next;
    }

    /**
     * @param  array{id: string, code: string}  $course
     * @return array{id: string, code: string, rows: list<array<string, mixed>>}
     */
    public function checklist(User $user, array $course, ?string $enrolmentId): array
    {
        $unlocked = LessonAccess::unlocked($user->id)
            ->where('lesson.offering_id', $course['id'])
            ->pluck('lesson.id')
            ->flip();
        $progress = $this->progress($enrolmentId);
        $rows = [];

        foreach ($this->released($course['id'])->get(self::COLUMNS) as $lesson) {
            $state = $this->state($progress->get($lesson->id), $unlocked->has($lesson->id));
            $opens = $lesson->opens_at === null ? null : (string) $lesson->opens_at;
            $rows[] = [
                'id' => $lesson->id,
                'sequence' => 'Lesson '.$lesson->position,
                'title' => $lesson->title,
                'state' => $state,
                'stateLabel' => $this->stateLabel($state, $opens),
            ];
        }

        return ['id' => $course['id'], 'code' => $course['code'], 'rows' => $rows];
    }

    /**
     * Every lesson this learner may see in the course, locked ones included so the row says what waits.
     */
    private function released(string $offeringId): Builder
    {
        return ReportRelease::lesson(DB::table('modules as m')->where('m.offering_id', $offeringId))
            ->orderBy('m.position')
            ->orderBy('m.id');
    }

    /**
     * @return Collection<string, object>
     */
    private function progress(?string $enrolmentId): Collection
    {
        if ($enrolmentId === null) {
            return collect();
        }

        return DB::table('lesson_progress')
            ->where('enrolment_id', $enrolmentId)
            ->get(['module_id', 'last_seen', 'completed_at'])
            ->keyBy('module_id');
    }

    private function state(?object $progress, bool $unlocked): string
    {
        if ($progress !== null && $progress->completed_at !== null) {
            return 'complete';
        }

        if ($progress !== null && $progress->last_seen !== null) {
            return 'in progress';
        }

        return $unlocked ? 'available' : 'locked';
    }

    private function stateLabel(string $state, ?string $opensAt): string
    {
        if ($state === 'complete') {
            return 'Done';
        }

        if ($state === 'in progress') {
            return 'In progress';
        }

        if ($state === 'locked') {
            return $this->opening($opensAt);
        }

        return 'Available';
    }

    /** A lesson the learner cannot open yet names the day it opens, or says it waits on the lesson before it. */
    private function opening(?string $opensAt): string
    {
        if ($opensAt === null) {
            return 'Locked';
        }

        $moment = Carbon::parse($opensAt)->timezone(config('app.timezone'));

        return $moment->gt(now(config('app.timezone'))) ? 'Opens '.$moment->format('j M') : 'Locked';
    }
}
