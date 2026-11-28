<?php

namespace App\Services\Admin;

use App\Models\AssessmentItem;
use App\Models\Assignment;
use App\Models\ClassSession;
use App\Models\Examination;
use App\Models\TeachingAllocation;
use Carbon\CarbonImmutable;

final class CalendarDeskPage
{
    /**
     * @return array{
     *     today: string,
     *     term: string,
     *     events: list<array<string, string>>,
     *     kinds: list<array{kind: string, tone: string}>,
     *     milestones: list<array<string, mixed>>,
     *     defaultTime: string,
     *     defaultCourse: string
     * }
     */
    public function read(): array
    {
        $now = CarbonImmutable::now(config('app.timezone'));
        $from = $now->subDays(30)->utc();
        $until = $now->addDays(120)->utc();
        $presenters = $this->presenters();

        $events = [
            ...$this->classes($from, $until, $presenters),
            ...$this->deadlines($from, $until),
            ...$this->examinations($from, $until),
        ];
        usort($events, fn (array $a, array $b): int => ($a['date'].$a['time']) <=> ($b['date'].$b['time']));

        return [
            'today' => $now->format('Y-m-d'),
            'term' => 'Institution schedule',
            'events' => $events,
            'kinds' => [
                ['kind' => 'Teaching', 'tone' => 'sky'],
                ['kind' => 'Deadline', 'tone' => 'amber'],
                ['kind' => 'Examination', 'tone' => 'rose'],
            ],
            'milestones' => [],
            'defaultTime' => '09:00',
            'defaultCourse' => 'Institution',
        ];
    }

    /** @return array<string, string> */
    private function presenters(): array
    {
        return TeachingAllocation::query()
            ->join('lecturers', 'lecturers.id', '=', 'teaching_allocations.lecturer_id')
            ->join('users', 'users.id', '=', 'lecturers.user_id')
            ->orderBy('users.full_name')
            ->pluck('users.full_name', 'teaching_allocations.offering_id')
            ->all();
    }

    /**
     * @param  array<string, string>  $presenters
     * @return list<array<string, string>>
     */
    private function classes(CarbonImmutable $from, CarbonImmutable $until, array $presenters): array
    {
        return ClassSession::query()
            ->with('offering.curriculumCourse.course:id,code')
            ->whereBetween('starts_at', [$from, $until])
            ->orderBy('starts_at')
            ->limit(200)
            ->get()
            ->map(function (ClassSession $session) use ($presenters): array {
                $starts = $session->starts_at->timezone(config('app.timezone'));
                $offering = $session->offering;

                return [
                    'id' => $session->id,
                    'date' => $starts->format('Y-m-d'),
                    'time' => $starts->format('H:i'),
                    'title' => $session->title,
                    'course' => $offering?->curriculumCourse?->course?->code ?? (string) $offering?->external_offering_id,
                    'kind' => 'Teaching',
                    'owner' => $presenters[$session->offering_id] ?? 'Course team',
                ];
            })
            ->all();
    }

    /** @return list<array<string, string>> */
    private function deadlines(CarbonImmutable $from, CarbonImmutable $until): array
    {
        return Assignment::query()
            ->with('item.gradebook.offering.curriculumCourse.course:id,code')
            ->whereBetween('due_at', [$from, $until])
            ->orderBy('due_at')
            ->limit(200)
            ->get()
            ->map(fn (Assignment $assignment): array => $this->event(
                $assignment->item,
                $assignment->due_at,
                'Deadline',
                'Assessment deadline',
            ))
            ->all();
    }

    /** @return list<array<string, string>> */
    private function examinations(CarbonImmutable $from, CarbonImmutable $until): array
    {
        return Examination::query()
            ->with('item.gradebook.offering.curriculumCourse.course:id,code')
            ->whereBetween('opens_at', [$from, $until])
            ->orderBy('opens_at')
            ->limit(100)
            ->get()
            ->map(fn (Examination $examination): array => $this->event(
                $examination->item,
                $examination->opens_at,
                'Examination',
                'Examinations Office',
            ))
            ->all();
    }

    /** @return array<string, string> */
    private function event(?AssessmentItem $item, CarbonImmutable $at, string $kind, string $owner): array
    {
        $offering = $item?->gradebook?->offering;
        $starts = $at->timezone(config('app.timezone'));

        return [
            'id' => (string) $item?->id,
            'date' => $starts->format('Y-m-d'),
            'time' => $starts->format('H:i'),
            'title' => $item?->title ?? 'Assessment',
            'course' => $offering?->curriculumCourse?->course?->code ?? (string) $offering?->external_offering_id,
            'kind' => $kind,
            'owner' => $owner,
        ];
    }
}
