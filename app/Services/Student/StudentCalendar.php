<?php

namespace App\Services\Student;

use App\Enums\CalendarEventKind;
use App\Models\User;
use App\Services\Academics\AcademicPeriod;
use Carbon\CarbonImmutable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * The learner's calendar desk: the month of dates their own registrations carry, the academic calendar
 * around them and the institutional dates recorded for their courses. A learner reads this desk and takes
 * it with them; recording an institutional date stays on the staff desk, so no writing door is offered here.
 */
final class StudentCalendar
{
    /** @var int Days in the past the desk still publishes, matching the staff calendar desk. */
    public const LOOKBACK_DAYS = 30;

    /** @var int Days ahead the desk publishes, matching the staff calendar desk. */
    public const LOOKAHEAD_DAYS = 120;

    public function __construct(
        private readonly StudentOverviewCourses $courses,
        private readonly StudentCalendarEvents $events,
        private readonly AcademicPeriod $period,
    ) {}

    /**
     * @return array<string, mixed> The props in the order resources/js/types/calendar/calendar.ts declares them.
     */
    public function build(User $user): array
    {
        $scope = $this->courses->build($user);
        $terms = $this->terms($scope['ids']);
        $now = CarbonImmutable::now(config('app.timezone'));

        return [
            'today' => $now->format('Y-m-d'),
            'term' => $this->heading($terms, $now),
            'events' => $this->events->build($user, $scope, $now->subDays(self::LOOKBACK_DAYS), $now->addDays(self::LOOKAHEAD_DAYS)),
            'kinds' => $this->kinds(),
            'milestones' => $this->milestones($terms, $now),
            // The editor is the only reader of these two, and a learner is never offered it.
            'defaultTime' => '',
            'defaultCourse' => '',
            'create_href' => null,
            'reference_href' => null,
            'flash' => null,
        ];
    }

    /**
     * The semesters this learner's courses sit in, oldest first. A course placed in a term the institution
     * has not dated yet keeps no line rather than a milestone with no day under it.
     *
     * @param  list<string>  $ids
     * @return list<object>
     */
    private function terms(array $ids): array
    {
        if ($ids === []) {
            return [];
        }

        return DB::table('offerings as o')
            ->join('semesters as t', 't.id', '=', 'o.semester_id')
            ->join('academic_sessions as s', 's.id', '=', 't.session_id')
            ->whereIn('o.id', $ids)
            ->whereNotNull('t.starts_on')
            ->orderBy('t.starts_on')
            ->orderBy('t.ends_on')
            ->distinct()
            ->get(['s.label', 't.position', 't.starts_on', 't.ends_on'])
            ->all();
    }

    /** @param list<object> $terms */
    private function heading(array $terms, CarbonImmutable $now): string
    {
        $today = $now->toDateString();
        $running = collect($terms)->first(fn (object $term): bool => $term->starts_on <= $today && ($term->ends_on === null || $term->ends_on >= $today));

        return $this->name($running ?? $terms[0] ?? null) ?: 'Academic calendar';
    }

    /**
     * The semester boundaries around this learner's courses, the desk's one view of the academic calendar.
     *
     * @param  list<object>  $terms
     * @return list<array<string, mixed>>
     */
    private function milestones(array $terms, CarbonImmutable $now): array
    {
        $dates = [];

        foreach ($terms as $term) {
            $name = $this->name($term);

            foreach (['begins' => $term->starts_on, 'ends' => $term->ends_on] as $edge => $day) {
                if ($name === '' || $day === null) {
                    continue;
                }

                $label = $name.' '.strtolower($edge);

                $dates[$label] = [
                    'label' => $label,
                    'date' => Carbon::parse((string) $day)->timezone(config('app.timezone'))->format('j M Y'),
                    'passed' => (string) $day < $now->toDateString(),
                ];
            }
        }

        return array_values($dates);
    }

    /** The semester as the institution names it, or nothing when the course has no term. */
    private function name(?object $term): string
    {
        if ($term === null || $term->position === null) {
            return '';
        }

        return trim($term->label.' '.$this->period->name((int) $term->position));
    }

    /** @return list<array{kind: string, tone: string}> */
    private function kinds(): array
    {
        return array_map(
            fn (CalendarEventKind $kind): array => ['kind' => $kind->value, 'tone' => $kind->tone()],
            CalendarEventKind::cases(),
        );
    }
}
