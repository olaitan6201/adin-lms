<?php

namespace App\Services\Admin;

use App\Enums\CalendarEventKind;
use App\Models\AssessmentItem;
use App\Models\Assignment;
use App\Models\CalendarEvent;
use App\Models\ClassSession;
use App\Models\Examination;
use App\Models\TeachingAllocation;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;

final class CalendarDeskPage
{
    /** @var int Days in the past the desk still publishes. */
    public const LOOKBACK_DAYS = 30;

    /** @var int Days ahead the desk publishes. */
    public const LOOKAHEAD_DAYS = 120;

    /**
     * @return array{
     *     today: string,
     *     term: string,
     *     events: list<array<string, string>>,
     *     kinds: list<array{kind: string, tone: string}>,
     *     milestones: list<array<string, mixed>>,
     *     defaultTime: string,
     *     defaultCourse: string,
     *     create_href: string|null,
     *     reference_href: string|null
     * }
     */
    public function read(User $actor): array
    {
        $now = CarbonImmutable::now(config('app.timezone'));
        $from = $now->subDays(self::LOOKBACK_DAYS)->utc();
        $until = $now->addDays(self::LOOKAHEAD_DAYS)->utc();

        $events = [
            ...$this->institutional($from, $until),
            ...$this->classes($from, $until),
            ...$this->deadlines($from, $until),
            ...$this->examinations($from, $until),
        ];
        usort($events, fn (array $a, array $b): int => ($a['date'].$a['time']) <=> ($b['date'].$b['time']));
        $canRecord = Gate::forUser($actor)->allows('create', CalendarEvent::class);

        return [
            'today' => $now->format('Y-m-d'),
            'term' => 'Institution schedule',
            'events' => $events,
            'kinds' => array_map(
                fn (CalendarEventKind $kind): array => ['kind' => $kind->value, 'tone' => $kind->tone()],
                CalendarEventKind::recordable(),
            ),
            'milestones' => [],
            'defaultTime' => '09:00',
            'defaultCourse' => 'Institution',
            'create_href' => $canRecord ? route('admin.calendar.events.store', absolute: false) : null,
            'reference_href' => $canRecord ? route('admin.calendar.events.references', absolute: false) : null,
        ];
    }

    /**
     * Institutional dates recorded on this desk, as opposed to the dates that belong
     * to a teaching or assessment record.
     *
     * @return list<array<string, string>>
     */
    private function institutional(CarbonImmutable $from, CarbonImmutable $until): array
    {
        return CalendarEvent::query()
            ->with('recorder:id,full_name')
            ->whereBetween('starts_at', [$from, $until])
            ->orderBy('starts_at')
            ->limit(200)
            ->get()
            ->map(fn (CalendarEvent $event): array => [
                'id' => $event->id,
                'date' => $event->starts_at->timezone(config('app.timezone'))->format('Y-m-d'),
                'time' => $event->starts_at->timezone(config('app.timezone'))->format('H:i'),
                'title' => $event->title,
                'course' => $event->reference ?: 'Institution',
                'kind' => $event->kind->value,
                'owner' => $event->recorder?->full_name ?: 'Registrar',
            ])
            ->all();
    }

    /** @return array<string, string> */
    /**
     * One presenter name per offering the window actually shows. Scoped to those offerings: read institution-wide
     * this joined every allocation in the register on every calendar view.
     *
     * @param  Collection<int, string>  $offeringIds
     * @return array<string, string>
     */
    private function presenters(Collection $offeringIds): array
    {
        if ($offeringIds->isEmpty()) {
            return [];
        }

        return TeachingAllocation::query()
            ->join('lecturers', 'lecturers.id', '=', 'teaching_allocations.lecturer_id')
            ->join('users', 'users.id', '=', 'lecturers.user_id')
            ->whereIn('teaching_allocations.offering_id', $offeringIds)
            ->orderBy('users.full_name')
            ->pluck('users.full_name', 'teaching_allocations.offering_id')
            ->all();
    }

    /** @return list<array<string, string>> */
    private function classes(CarbonImmutable $from, CarbonImmutable $until): array
    {
        $sessions = ClassSession::query()
            ->with('offering.curriculumCourse.course:id,code')
            ->whereBetween('starts_at', [$from, $until])
            ->orderBy('starts_at')
            ->limit(200)
            ->get();
        $presenters = $this->presenters($sessions->pluck('offering_id')->filter()->unique());

        return $sessions
            ->map(function (ClassSession $session) use ($presenters): array {
                $starts = $session->starts_at->timezone(config('app.timezone'));
                $offering = $session->offering;

                return [
                    'id' => $session->id,
                    'date' => $starts->format('Y-m-d'),
                    'time' => $starts->format('H:i'),
                    'title' => $session->title,
                    'course' => $offering?->curriculumCourse?->course?->code ?? (string) $offering?->external_offering_id,
                    'kind' => CalendarEventKind::Teaching->value,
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
                CalendarEventKind::Deadline,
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
                CalendarEventKind::Examination,
                'Examinations Office',
            ))
            ->all();
    }

    /** @return array<string, string> */
    private function event(?AssessmentItem $item, CarbonImmutable $at, CalendarEventKind $kind, string $owner): array
    {
        $offering = $item?->gradebook?->offering;
        $starts = $at->timezone(config('app.timezone'));

        return [
            'id' => (string) $item?->id,
            'date' => $starts->format('Y-m-d'),
            'time' => $starts->format('H:i'),
            'title' => $item?->title ?? 'Assessment',
            'course' => $offering?->curriculumCourse?->course?->code ?? (string) $offering?->external_offering_id,
            'kind' => $kind->value,
            'owner' => $owner,
        ];
    }
}
