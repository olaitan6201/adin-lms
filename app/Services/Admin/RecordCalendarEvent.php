<?php

namespace App\Services\Admin;

use App\Enums\CalendarAuditAction;
use App\Enums\CalendarEventKind;
use App\Http\Requests\Admin\StoreCalendarEventRequest;
use App\Models\AuditLog;
use App\Models\CalendarEvent;
use Carbon\CarbonImmutable;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/**
 * Writes an institutional date recorded on the calendar desk and audits it in the
 * same transaction, mirroring the other admin desk writers.
 */
final class RecordCalendarEvent
{
    /**
     * Records the date and its audit row together, so a date is never listed without the
     * entry that says who put it there. The natural pair (title, starts_at) is unique in the
     * store: a repeated submit is reported as a form error instead of a second identical date.
     *
     * @throws ValidationException when the date is already on the calendar
     */
    public function record(StoreCalendarEventRequest $request): CalendarEvent
    {
        $actor = $request->user();
        Gate::forUser($actor)->authorize('create', CalendarEvent::class);
        $data = $request->validated();
        $startsAt = $this->startsAt($data['date'], $data['time']);

        try {
            return DB::transaction(function () use ($actor, $data, $startsAt): CalendarEvent {
                $event = CalendarEvent::query()->create([
                    'title' => trim($data['title']),
                    'kind' => CalendarEventKind::from($data['kind']),
                    'starts_at' => $startsAt,
                    'reference' => $data['reference'] ?? null,
                    'recorded_by' => $actor->id,
                ]);
                AuditLog::query()->forceCreate([
                    'actor_id' => $actor->id,
                    'subject_key' => $event->getTable().':'.$event->id,
                    'action' => CalendarAuditAction::EventRecorded->value,
                    'occurred_at' => now(),
                    'details' => [
                        'title' => $event->title,
                        'kind' => $event->kind->value,
                        'starts_at' => $event->starts_at->toIso8601String(),
                        'reference' => $event->reference,
                    ],
                ]);

                return $event;
            }, 3);
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages([
                'title' => 'That date is already recorded on the institution calendar.',
            ]);
        }
    }

    /** Editors work in the application timezone; the store keeps an absolute instant. */
    private function startsAt(string $date, string $time): CarbonImmutable
    {
        return CarbonImmutable::parse($date.' '.$time, config('app.timezone'))->utc();
    }
}
