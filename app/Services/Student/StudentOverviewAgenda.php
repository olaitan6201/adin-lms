<?php

namespace App\Services\Student;

use App\Enums\EnrolmentStatus;
use App\Enums\Learning\ClassStatus;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Number;
use Illuminate\Support\Str;

/**
 * Scheduled classes, assignment dues and exam windows opening for this learner in the next fortnight.
 *
 * @phpstan-type ScopeShape array{ids: list<string>, codes: array<string, string>, enrolmentIds: list<string>}
 */
final class StudentOverviewAgenda
{
    private const DAYS = 14;

    private const SHOW = 6;

    /**
     * The window this agenda actually reads, spelled for the two places that promise it. Weeks when the
     * horizon is a whole number of them, days otherwise, so editing DAYS cannot leave stale prose.
     */
    public function horizon(): string
    {
        $weeks = intdiv(self::DAYS, 7);
        $span = self::DAYS % 7 === 0 && $weeks > 0
            ? Number::spell($weeks).' '.Str::plural('week', $weeks)
            : self::DAYS.' '.Str::plural('day', self::DAYS);

        return 'the next '.$span;
    }

    /**
     * @param  ScopeShape  $courses
     * @return list<array<string, mixed>>
     */
    public function build(User $user, array $courses): array
    {
        if ($courses['ids'] === []) {
            return [];
        }

        $horizon = now()->addDays(self::DAYS);

        return $this->scheduled($courses, $horizon)
            ->concat($this->dueDates($courses, $horizon))
            ->concat($this->exams($user, $courses, $horizon))
            ->sortBy('sort')
            ->take(self::SHOW)
            ->values()
            ->map(fn (array $item): array => collect($item)->except('sort')->all())
            ->all();
    }

    /**
     * @param  ScopeShape  $courses
     */
    private function scheduled(array $courses, Carbon $horizon): Collection
    {
        return DB::table('classes as cl')
            ->whereIn('cl.offering_id', $courses['ids'])
            ->where('cl.status', ClassStatus::Scheduled)
            ->where('cl.starts_at', '>', now())
            ->where('cl.starts_at', '<=', $horizon)
            ->orderBy('cl.starts_at')
            ->orderBy('cl.id')
            ->get(['cl.id', 'cl.title', 'cl.starts_at', 'cl.offering_id'])
            ->map(fn (object $row): array => $this->moment(
                (string) $row->id,
                (string) $row->starts_at,
                (string) $row->title,
                $this->code($courses, (string) $row->offering_id).' · live class',
            ));
    }

    /**
     * @param  ScopeShape  $courses
     */
    private function dueDates(array $courses, Carbon $horizon): Collection
    {
        return DB::table('assignments as a')
            ->join('assessment_items as i', 'i.id', '=', 'a.item_id')
            ->join('gradebooks as b', 'b.id', '=', 'i.gradebook_id')
            ->whereIn('b.offering_id', $courses['ids'])
            ->where('a.opens_at', '<=', now())
            ->where('a.due_at', '>', now())
            ->where('a.due_at', '<=', $horizon)
            ->orderBy('a.due_at')
            ->orderBy('a.id')
            ->get(['a.id', 'i.title', 'a.due_at', 'b.offering_id'])
            ->map(fn (object $row): array => $this->moment(
                (string) $row->id,
                (string) $row->due_at,
                (string) $row->title,
                $this->code($courses, (string) $row->offering_id).' · assignment due',
            ));
    }

    /**
     * Examination windows opening in the window, shifted by this learner's own accommodation.
     *
     * @param  ScopeShape  $courses
     */
    private function exams(User $user, array $courses, Carbon $horizon): Collection
    {
        $found = DB::table('examinations as ex')
            ->join('assessment_items as i', 'i.id', '=', 'ex.item_id')
            ->join('gradebooks as b', 'b.id', '=', 'i.gradebook_id')
            ->join('enrolments as e', 'e.offering_id', '=', 'b.offering_id')
            ->join('students as st', 'st.id', '=', 'e.student_id')
            ->leftJoin('accommodations as ac', fn ($join) => $join->on('ac.exam_id', '=', 'ex.id')
                ->on('ac.enrolment_id', '=', 'e.id'))
            ->where('st.user_id', $user->id)
            ->where('e.status', EnrolmentStatus::Registered)
            ->whereIn('b.offering_id', $courses['ids'])
            ->orderBy('ex.opens_at')
            ->orderBy('ex.id')
            ->get(['ex.id', 'ex.opens_at', 'ex.duration_seconds', 'i.title', 'b.offering_id', 'ac.overrides']);
        $rows = collect();

        foreach ($found as $exam) {
            $rules = json_decode($exam->overrides ?? '{}', true);
            $opens = Carbon::parse($rules['opens_at'] ?? $exam->opens_at)->timezone(config('app.timezone'));
            if ($opens->lte(now()) || $opens->gt($horizon)) {
                continue;
            }

            $rows->push($this->moment(
                (string) $exam->id,
                $opens->toIso8601String(),
                (string) $exam->title,
                sprintf('%s · exam opens, %s min', $this->code($courses, (string) $exam->offering_id), intdiv((int) $exam->duration_seconds, 60)),
            ));
        }

        return $rows;
    }

    /**
     * @param  array{codes: array<string, string>}  $courses
     */
    private function code(array $courses, string $offeringId): string
    {
        return $courses['codes'][$offeringId] ?? 'Course';
    }

    /**
     * @return array<string, mixed>
     */
    private function moment(string $id, string $at, string $title, string $meta): array
    {
        $moment = Carbon::parse($at)->timezone(config('app.timezone'));
        $day = match (true) {
            $moment->isToday() => 'Today',
            $moment->isTomorrow() => 'Tomorrow',
            default => $moment->format('j M'),
        };

        return [
            'id' => $id,
            'when' => $day.', '.$moment->format('H:i'),
            'iso' => $moment->toIso8601String(),
            'today' => $moment->isToday(),
            'title' => $title,
            'meta' => $meta,
            'sort' => $moment->getTimestamp(),
        ];
    }
}
