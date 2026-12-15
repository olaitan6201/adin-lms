<?php

namespace App\Services\Student;

use App\Enums\BookingState;
use App\Enums\CalendarEventKind;
use App\Enums\EnrolmentStatus;
use App\Enums\Learning\ClassStatus;
use App\Models\CalendarEvent;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * The dated rows a learner's calendar desk shows: their own classes, assignment deadlines and examination
 * windows, plus the institutional dates recorded on the staff desk that name one of their courses or name
 * no course at all. Every row is one date the learner already has a claim to see; nothing here reads a
 * script, a key or a mark.
 *
 * @phpstan-type ScopeShape array{ids: list<string>, codes: array<string, string>}
 */
final class StudentCalendarEvents
{
    /**
     * @param  ScopeShape  $scope
     * @return list<array<string, string>> in date order
     */
    public function build(User $user, array $scope, CarbonImmutable $from, CarbonImmutable $until): array
    {
        if ($scope['ids'] === []) {
            return [];
        }

        $rows = [
            ...$this->classes($scope, $from, $until),
            ...$this->meetings($user, $scope, $from, $until),
            ...$this->deadlines($scope, $from, $until),
            ...$this->examinations($user, $scope, $from, $until),
            ...$this->institutional($scope, $from, $until),
        ];
        usort($rows, fn (array $a, array $b): int => ($a['date'].$a['time']) <=> ($b['date'].$b['time']));

        return $rows;
    }

    /**
     * @param  ScopeShape  $scope
     * @return list<array<string, string>>
     */
    private function classes(array $scope, CarbonImmutable $from, CarbonImmutable $until): array
    {
        return DB::table('classes as cl')
            ->join('offerings as o', 'o.id', '=', 'cl.offering_id')
            ->leftJoin('lecturers as l', 'l.id', '=', 'o.lead_lecturer_id')
            ->leftJoin('users as u', 'u.id', '=', 'l.user_id')
            ->whereIn('cl.offering_id', $scope['ids'])
            ->where('cl.status', ClassStatus::Scheduled->value)
            ->whereBetween('cl.starts_at', [$from->utc(), $until->utc()])
            ->orderBy('cl.starts_at')
            ->orderBy('cl.id')
            ->limit(200)
            ->get(['cl.id', 'cl.title', 'cl.starts_at', 'cl.offering_id', 'u.full_name'])
            ->map(fn (object $row): array => $this->row(
                (string) $row->id,
                (string) $row->starts_at,
                (string) $row->title,
                $this->code($scope, (string) $row->offering_id),
                CalendarEventKind::Teaching,
                trim((string) $row->full_name) ?: 'Course team',
            ))
            ->all();
    }

    /**
     * A meeting the lecturer has accepted is a date the learner keeps, so it appears beside their classes.
     * An unanswered request stays off the calendar and on the bookings board alone: a date nobody agreed to
     * is not a commitment the desk can honour, and the learner still has a time to be free at.
     *
     * @param  ScopeShape  $scope
     * @return list<array<string, string>>
     */
    private function meetings(User $user, array $scope, CarbonImmutable $from, CarbonImmutable $until): array
    {
        return DB::table('bookings as b')
            ->join('booking_slots as s', 's.id', '=', 'b.slot_id')
            ->join('students as st', 'st.id', '=', 'b.student_id')
            ->leftJoin('lecturers as l', 'l.id', '=', 's.lecturer_id')
            ->leftJoin('users as u', 'u.id', '=', 'l.user_id')
            ->where('st.user_id', $user->id)
            ->where('b.state', BookingState::Confirmed->value)
            ->whereNull('s.withdrawn_at')
            ->whereBetween('s.starts_at', [$from->utc(), $until->utc()])
            ->orderBy('s.starts_at')
            ->orderBy('b.id')
            ->limit(60)
            ->get(['b.id', 's.starts_at', 's.topic', 's.offering_id', 'u.full_name'])
            ->map(fn (object $row): array => $this->row(
                (string) $row->id,
                (string) $row->starts_at,
                (string) $row->topic,
                $this->code($scope, (string) $row->offering_id),
                CalendarEventKind::Booking,
                trim((string) $row->full_name) ?: 'Lecturer',
            ))
            ->all();
    }

    /**
     * Due dates ahead of their opening are kept: the desk plans a fortnight of work the overview agenda
     * lists only what can be handed in today.
     *
     * @param  ScopeShape  $scope
     * @return list<array<string, string>>
     */
    private function deadlines(array $scope, CarbonImmutable $from, CarbonImmutable $until): array
    {
        return DB::table('assignments as a')
            ->join('assessment_items as i', 'i.id', '=', 'a.item_id')
            ->join('gradebooks as b', 'b.id', '=', 'i.gradebook_id')
            ->whereIn('b.offering_id', $scope['ids'])
            ->whereBetween('a.due_at', [$from->utc(), $until->utc()])
            ->orderBy('a.due_at')
            ->orderBy('a.id')
            ->limit(200)
            ->get(['a.id', 'i.title', 'a.due_at', 'b.offering_id'])
            ->map(fn (object $row): array => $this->row(
                (string) $row->id,
                (string) $row->due_at,
                (string) $row->title,
                $this->code($scope, (string) $row->offering_id),
                CalendarEventKind::Deadline,
                'Assessment deadline',
            ))
            ->all();
    }

    /**
     * The window as this learner opens it: an accommodation that moves their own start wins over the
     * published column, exactly as it does on their exam desk.
     *
     * @param  ScopeShape  $scope
     * @return list<array<string, string>>
     */
    private function examinations(User $user, array $scope, CarbonImmutable $from, CarbonImmutable $until): array
    {
        return DB::table('examinations as ex')
            ->join('assessment_items as i', 'i.id', '=', 'ex.item_id')
            ->join('gradebooks as b', 'b.id', '=', 'i.gradebook_id')
            ->join('enrolments as e', 'e.offering_id', '=', 'b.offering_id')
            ->join('students as st', 'st.id', '=', 'e.student_id')
            ->leftJoin('accommodations as ac', fn ($join) => $join->on('ac.exam_id', '=', 'ex.id')
                ->on('ac.enrolment_id', '=', 'e.id'))
            ->where('st.user_id', $user->id)
            ->where('e.status', EnrolmentStatus::Registered->value)
            ->whereIn('b.offering_id', $scope['ids'])
            ->whereBetween('ex.opens_at', [$from->utc(), $until->utc()])
            ->orderBy('ex.opens_at')
            ->orderBy('ex.id')
            ->limit(100)
            ->get(['ex.id', 'ex.opens_at', 'i.title', 'b.offering_id', 'ac.overrides'])
            ->map(function (object $row) use ($scope): array {
                $rules = json_decode((string) $row->overrides, true);

                return $this->row(
                    (string) $row->id,
                    (string) ($rules['opens_at'] ?? $row->opens_at),
                    (string) $row->title,
                    $this->code($scope, (string) $row->offering_id),
                    CalendarEventKind::Examination,
                    'Examinations Office',
                );
            })
            ->all();
    }

    /**
     * Institutional dates are recorded against at most one catalogue course, so a date that names another
     * course stays off this learner's desk. One that names no course belongs to the whole institution.
     *
     * @param  ScopeShape  $scope
     * @return list<array<string, string>>
     */
    private function institutional(array $scope, CarbonImmutable $from, CarbonImmutable $until): array
    {
        return CalendarEvent::query()
            ->with('recorder:id,full_name')
            ->whereBetween('starts_at', [$from->utc(), $until->utc()])
            ->where(function ($query) use ($scope): void {
                $query->whereNull('reference')->orWhereIn('reference', array_values($scope['codes']));
            })
            ->orderBy('starts_at')
            ->limit(200)
            ->get()
            ->map(fn (CalendarEvent $event): array => $this->row(
                $event->id,
                $event->starts_at,
                $event->title,
                $event->reference ?: 'Institution',
                $event->kind,
                $event->recorder?->full_name ?: 'Registrar',
            ))
            ->all();
    }

    /** @param ScopeShape $scope */
    private function code(array $scope, string $offeringId): string
    {
        return $scope['codes'][$offeringId] ?? 'Course';
    }

    /** @return array<string, string> One row in the shape the shared desk draws. */
    private function row(string $id, mixed $at, string $title, string $course, CalendarEventKind $kind, string $owner): array
    {
        $moment = Carbon::parse((string) $at)->timezone(config('app.timezone'));

        return [
            'id' => $id,
            'date' => $moment->format('Y-m-d'),
            'time' => $moment->format('H:i'),
            'title' => $title,
            'course' => $course,
            'kind' => $kind->value,
            'owner' => $owner,
        ];
    }
}
