<?php

namespace App\Services\Student;

use App\Enums\Learning\LessonKind;
use App\Models\User;
use App\Services\Insights\ReportRelease;
use Illuminate\Support\Str;

/**
 * The lesson this learner was last working on, the prose that describes it and the figure strip.
 *
 * @phpstan-type ScopeShape array{
 *     ids: list<string>, codes: array<string, string>, enrolments: array<string, string>,
 *     enrolmentIds: list<string>, thisWeek: int, rows: list<array<string, mixed>>
 * }
 */
final class StudentOverviewStudy
{
    public function __construct(
        private readonly StudentOverviewCourses $courses,
        private readonly StudentOverviewFigures $figures,
    ) {}

    /**
     * @param  ScopeShape  $courses
     * @return array{study: array<string, mixed>|null, resume: array<string, string>|null, downloadable: bool}
     */
    public function build(User $user, array $courses): array
    {
        $lesson = $courses['ids'] === [] ? null : $this->lesson($user, $courses);

        if ($lesson === null) {
            return ['study' => null, 'resume' => null, 'downloadable' => false];
        }

        $offering = $this->offering($courses, (string) $lesson->offering_id);
        $downloadable = $this->downloadable($user, $courses['ids']);

        return [
            'study' => [
                'code' => $offering['code'],
                'title' => $this->title($lesson),
                'summary' => $this->summary($user, $courses, $lesson, $offering),
                'progress' => (int) $offering['progress'],
                'href' => route('student.courses.play', $lesson->offering_id, false).'#lesson-'.$lesson->id,
                'offlineHref' => $downloadable ? route('student.downloads', [], false) : null,
                'figures' => $this->figures->build($user, $courses),
            ],
            'resume' => [
                'label' => 'Resume '.$offering['code'],
                'href' => route('student.courses.play', $lesson->offering_id, false),
            ],
            'downloadable' => $downloadable,
        ];
    }

    /**
     * The lesson last opened, or the first unlocked lesson this learner has not finished.
     *
     * @param  ScopeShape  $courses
     */
    private function lesson(User $user, array $courses): ?object
    {
        $seen = $this->courses->lessons($user, $courses['ids'])
            ->join('lesson_progress as lp', fn ($join) => $join->on('lp.module_id', '=', 'm.id')
                ->whereIn('lp.enrolment_id', $courses['enrolmentIds']))
            ->whereNotNull('lp.last_seen')
            ->orderByDesc('lp.last_seen')
            ->orderBy('m.id')
            ->first(['m.id', 'm.title', 'm.kind', 'm.position', 'm.offering_id']);

        if ($seen !== null) {
            return $seen;
        }

        return $this->courses->lessons($user, $courses['ids'])
            ->whereNotExists(function ($query) use ($courses): void {
                $query->from('lesson_progress as lp')
                    ->whereColumn('lp.module_id', '=', 'm.id')
                    ->whereIn('lp.enrolment_id', $courses['enrolmentIds'])
                    ->whereNotNull('lp.completed_at');
            })
            ->orderBy('m.position')
            ->orderBy('m.id')
            ->first(['m.id', 'm.title', 'm.kind', 'm.position', 'm.offering_id']);
    }

    /**
     * @param  ScopeShape  $courses
     * @return array<string, mixed>
     */
    private function offering(array $courses, string $offeringId): array
    {
        foreach ($courses['rows'] as $row) {
            if ($row['id'] === $offeringId) {
                return $row;
            }
        }

        return [
            'id' => $offeringId,
            'code' => $courses['codes'][$offeringId] ?? 'Course',
            'progress' => 0,
            'lessonsCompleted' => 0,
            'lessonsTotal' => 0,
        ];
    }

    private function title(object $lesson): string
    {
        $weekly = (string) $lesson->kind === LessonKind::Weekly->value;

        return $weekly ? 'Week '.$lesson->position.' · '.$lesson->title : (string) $lesson->title;
    }

    /**
     * Released material named in prose, then the lessons this learner still has to open.
     *
     * @param  ScopeShape  $courses
     * @param  array<string, mixed>  $offering
     */
    private function summary(User $user, array $courses, object $lesson, array $offering): string
    {
        $titles = ReportRelease::material(
            $this->courses->lessons($user, $courses['ids'])
                ->where('m.id', $lesson->id)
                ->join('learning_materials as resource', 'resource.module_id', '=', 'm.id')
        )->pluck('resource.title')->map(fn ($title): string => (string) $title)->unique()->values()->all();
        $left = max((int) $offering['lessonsTotal'] - (int) $offering['lessonsCompleted'], 0);

        return $this->prose($titles).' '.$this->remaining($left, (string) $offering['code']);
    }

    /**
     * @param  list<string>  $titles
     */
    private function prose(array $titles): string
    {
        if ($titles === []) {
            return 'No material has been released for this lesson yet.';
        }

        if (count($titles) === 1) {
            return $titles[0].' is ready in this lesson.';
        }

        $last = array_pop($titles);

        return implode(', ', $titles).' and '.$last.' are ready in this lesson.';
    }

    private function remaining(int $lessons, string $code): string
    {
        return $lessons === 0
            ? 'You have opened every released lesson in '.$code.'.'
            : 'You have '.$lessons.' '.Str::plural('lesson', $lessons).' left in '.$code.'.';
    }

    /**
     * Whether this learner actually has a released file they could take offline anywhere in scope.
     *
     * @param  list<string>  $ids
     */
    private function downloadable(User $user, array $ids): bool
    {
        if ($ids === []) {
            return false;
        }

        return $this->courses->lessons($user, $ids)
            ->join('learning_materials as resource', 'resource.module_id', '=', 'm.id')
            ->where('resource.download_allowed', true)
            ->exists();
    }
}
