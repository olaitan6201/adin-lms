<?php

namespace Tests\Feature\Insights;

use App\Enums\EnrolmentStatus;
use App\Enums\OfferingStatus;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Number;

/**
 * The administration landing's headline cards rebuilt from the campus rows: which session the desk is supposed to
 * be reporting, the four counts, the movement beside each and the completion share per faculty. Nothing here calls
 * an Insights service, so a landing that counts an unapproved offering, a withdrawn seat or a class of a different
 * session disagrees with this oracle instead of agreeing with itself.
 */
trait AdminCardTotals
{
    use AdminCardSeries;
    use DepartmentalQueries;

    /** @return object{id: string, label: string, starts_on: string} the session the landing reports: the most recently begun */
    private function runningSession(): object
    {
        return DB::table('academic_sessions')
            ->where('starts_on', '<=', now('UTC')->toDateString())
            ->orderByDesc('starts_on')->orderBy('id')
            ->firstOrFail(['id', 'label', 'starts_on']);
    }

    /** @return Builder the offerings of one academic session, beside the course, department and term the cards group by */
    private function sessionScope(string $session): Builder
    {
        return $this->scope(null)->where('t.session_id', $session);
    }

    /** @return array<string, string|null> the four headline cards, keyed by the label each card prints */
    private function adminCards(string $session): array
    {
        $series = $this->adminSeries($session);
        $coverage = $series['material'] === [] ? null : (int) end($series['material']);

        return [
            'Registered students' => Number::format($this->sessionLearners($session)),
            'Active course offerings' => Number::format($this->publishedOfferings($session)),
            'Active lecturers' => Number::format($this->teachingLecturers($session)),
            'Material completed' => $coverage === null ? null : "{$coverage}%",
        ];
    }

    /** @return array<string, string|null> the movement beside each card, against the session begun just before */
    private function adminDeltas(string $session): array
    {
        $started = (string) DB::table('academic_sessions')->where('id', $session)->value('starts_on');
        $prior = $this->priorCounts($started);

        if ($prior === null) {
            return array_fill_keys(array_keys($this->adminCards($session)), null);
        }

        $coverage = $this->adminSeries($session)['material'];
        $finished = $coverage === [] || $prior['material'] === null ? null : $this->step((int) end($coverage), $prior['material']);

        return [
            'Registered students' => $this->relative($this->sessionLearners($session), $prior['students']),
            'Active course offerings' => $this->step($this->publishedOfferings($session), $prior['offerings']),
            'Active lecturers' => $this->step($this->teachingLecturers($session), $prior['lecturers']),
            'Material completed' => $finished === null ? null : $finished.' pts',
        ];
    }

    /** The sentence beside each card: whether an earlier session exists to state a movement against. */
    private function deltaLabel(string $session): string
    {
        $starts = (string) DB::table('academic_sessions')->where('id', $session)->value('starts_on');

        return DB::table('academic_sessions')->where('starts_on', '<', $starts)->exists() ? 'vs last session' : 'No prior session recorded';
    }

    /** @return array{students: int, offerings: int, lecturers: int, material: int|null}|null the earlier session's counts */
    private function priorCounts(string $startedOn): ?array
    {
        $prior = DB::table('academic_sessions')->where('starts_on', '<', $startedOn)
            ->orderByDesc('starts_on')->orderByDesc('id')->value('id');

        if ($prior === null) {
            return null;
        }

        $held = $this->scope(null)->where('t.session_id', (string) $prior);
        $published = (clone $held)->where('o.status', OfferingStatus::Published->value);
        $lessons = $this->lessonFirsts((string) $prior);

        return [
            'students' => (clone $held)->join('enrolments as e', 'e.offering_id', '=', 'o.id')
                ->where('e.status', EnrolmentStatus::Registered->value)->distinct()->count('e.student_id'),
            'offerings' => (clone $published)->count(),
            'lecturers' => (clone $published)->join('teaching_allocations as ta', 'ta.offering_id', '=', 'o.id')
                ->distinct()->count('ta.lecturer_id'),
            'material' => $lessons->isEmpty() ? null : (int) round(100 * $lessons->whereNotNull('at')->count() / $lessons->count()),
        ];
    }

    /** @return list<array{label: string, value: int}> the completion share the department drill-down prints */
    private function adminParticipation(string $session): array
    {
        $rows = $this->sessionScope($session)->reorder()
            ->join('enrolments as e', 'e.offering_id', '=', 'o.id')
            ->where('e.status', EnrolmentStatus::Registered->value)
            ->join('faculties as f', 'f.id', '=', 'd.faculty_id')
            ->leftJoin('lesson_progress as lp', function (JoinClause $join): void {
                $join->on('lp.enrolment_id', '=', 'e.id');
                $join->whereNotNull('lp.completed_at');
            })
            ->groupBy('f.id', 'f.name')->select('f.id', 'f.name')
            ->selectRaw('count(distinct e.id) as seats, count(distinct lp.enrolment_id) as finished')
            ->orderBy('f.name')->orderBy('f.id')->get();

        return $rows->map(fn (object $faculty): array => [
            'label' => (string) $faculty->name,
            'value' => $this->share((int) $faculty->finished, (int) $faculty->seats),
        ])->all();
    }

    /** The sentence under the department drill-down, or nothing while one faculty is all there is to compare. */
    private function participationNote(array $metrics): ?string
    {
        if (count($metrics) < 2) {
            return null;
        }

        $weakest = collect($metrics)->sortBy('value')->first();
        $gap = (int) round(collect($metrics)->avg('value')) - $weakest['value'];

        return "{$weakest['label']} trails the faculty average by {$gap} points on lesson completion.";
    }

    private function sessionLearners(string $session): int
    {
        return $this->sessionScope($session)->join('enrolments as e', 'e.offering_id', '=', 'o.id')
            ->where('e.status', EnrolmentStatus::Registered->value)->distinct()->count('e.student_id');
    }

    private function publishedOfferings(string $session): int
    {
        return $this->sessionScope($session)->where('o.status', OfferingStatus::Published->value)->count();
    }

    private function teachingLecturers(string $session): int
    {
        return $this->sessionScope($session)->where('o.status', OfferingStatus::Published->value)
            ->join('teaching_allocations as ta', 'ta.offering_id', '=', 'o.id')->distinct()->count('ta.lecturer_id');
    }

    private function share(int $finished, int $seats): int
    {
        return $seats === 0 ? 0 : (int) round(100 * $finished / $seats);
    }

    private function relative(int $now, int $was): ?string
    {
        if ($was === 0) {
            return null;
        }

        $change = ($now - $was) / $was * 100;

        return ($change >= 0 ? '+' : '-').number_format(abs($change), 1).'%';
    }

    private function step(int $now, ?int $was): ?string
    {
        if ($was === null) {
            return null;
        }

        $change = $now - $was;

        return $change === 0 ? '0' : ($change > 0 ? '+' : '-').abs($change);
    }
}
