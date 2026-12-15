<?php

namespace App\Services\Booking;

use App\Enums\BookingAuditAction;
use App\Enums\Learning\MeetingProvider;
use App\Models\AuditLog;
use App\Models\BookingSlot;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Puts a lecturer's own times on the board and takes them back off. Each entry is one dated time the
 * lecturer chose: the portal does not expand a weekly rule into slots, so nothing here repeats.
 */
final class SlotPublisher
{
    public function __construct(
        private readonly BookingAccess $access,
        private readonly BookingNotices $notices,
    ) {}

    /**
     * @param  array{topic: string, brief: string|null, offering_id: string|null, duration: int, capacity: int, starts: list<CarbonImmutable>, meeting_provider: MeetingProvider|null, meeting_link: string|null}  $data
     * @return list<BookingSlot>
     */
    public function publish(User $actor, array $data): array
    {
        $lecturerId = $this->access->lecturerId($actor);
        abort_if($lecturerId === null, 403, 'This account has no lecturer profile.');
        $this->assertTeaches($lecturerId, $data['offering_id']);
        $this->assertFresh($lecturerId, $data['starts']);

        return DB::transaction(function () use ($actor, $lecturerId, $data): array {
            $slots = [];

            foreach ($data['starts'] as $start) {
                $slots[] = $this->open($actor, $lecturerId, $start, $data);
            }

            return $slots;
        }, 3);
    }

    public function withdraw(User $actor, BookingSlot $slot): BookingSlot
    {
        return DB::transaction(function () use ($actor, $slot): BookingSlot {
            $locked = BookingSlot::lockForUpdate()->findOrFail($slot->id);

            if ($locked->withdrawn_at !== null) {
                return $locked;
            }

            $locked->forceFill(['withdrawn_at' => now()])->save();
            $this->audit($actor, $locked, BookingAuditAction::SlotWithdrawn);
            $this->notices->withdrawn($locked);

            return $locked;
        }, 3);
    }

    /**
     * @param  array{topic: string, brief: string|null, offering_id: string|null, duration: int, capacity: int, meeting_provider: MeetingProvider|null, meeting_link: string|null}  $data
     */
    private function open(User $actor, string $lecturerId, CarbonImmutable $start, array $data): BookingSlot
    {
        $meeting = $this->meeting($data['meeting_provider'], $data['meeting_link']);

        $slot = BookingSlot::forceCreate([
            'lecturer_id' => $lecturerId,
            'offering_id' => $data['offering_id'],
            'topic' => $data['topic'],
            'brief' => $data['brief'],
            'starts_at' => $start,
            'ends_at' => $start->addMinutes($data['duration']),
            'duration_minutes' => $data['duration'],
            'capacity' => $data['capacity'],
        ] + $meeting);

        $this->audit($actor, $slot, BookingAuditAction::SlotPublished);

        return $slot;
    }

    /**
     * A Jitsi room is minted the way a scheduled class mints one so the portal has a single room naming
     * scheme; every other linked provider carries the address the lecturer supplied.
     *
     * @return array{meeting_provider: string|null, meeting_room: string|null, meeting_url: string|null}
     */
    private function meeting(?MeetingProvider $provider, ?string $link): array
    {
        if ($provider === null) {
            return ['meeting_provider' => null, 'meeting_room' => null, 'meeting_url' => null];
        }

        if ($provider === MeetingProvider::Jitsi) {
            $room = 'adin-'.strtolower((string) Str::ulid());
            $domain = trim((string) config('learning.conferencing.jitsi.domain'), '/');

            return [
                'meeting_provider' => $provider->value,
                'meeting_room' => $room,
                'meeting_url' => 'https://'.$domain.'/'.$room,
            ];
        }

        return ['meeting_provider' => $provider->value, 'meeting_room' => null, 'meeting_url' => $link];
    }

    /** A course-scoped slot may only be opened against a course the lecturer actually teaches. */
    private function assertTeaches(string $lecturerId, ?string $offeringId): void
    {
        if ($offeringId === null) {
            return;
        }

        $leads = DB::table('offerings')->where('id', $offeringId)->where('lead_lecturer_id', $lecturerId)->exists();
        $allocated = DB::table('teaching_allocations')->where('offering_id', $offeringId)->where('lecturer_id', $lecturerId)->exists();
        abort_unless($leads || $allocated, 403, 'You can only scope a time to a course you teach.');
    }

    /**
     * The natural key is lecturer and start instant, so the same time cannot be offered twice. Checked
     * before the insert to answer with the time to fix rather than a database error.
     *
     * @param  list<CarbonImmutable>  $starts
     */
    private function assertFresh(string $lecturerId, array $starts): void
    {
        $clashing = BookingSlot::where('lecturer_id', $lecturerId)
            ->whereIn('starts_at', $starts)
            ->pluck('starts_at')
            ->map(fn ($at): string => CarbonImmutable::parse((string) $at)->timezone(config('app.timezone'))->format('D d M Y, H:i'))
            ->all();

        if ($clashing !== []) {
            throw ValidationException::withMessages([
                'times' => 'You already offer '.implode(', ', $clashing).'. Choose another time.',
            ]);
        }
    }

    private function audit(User $actor, BookingSlot $slot, BookingAuditAction $action): void
    {
        AuditLog::forceCreate([
            'actor_id' => $actor->id,
            'subject_key' => AuditLog::subject($slot),
            'action' => $action->value,
            'occurred_at' => now(),
            'details' => [
                'lecturer' => $slot->lecturer_id,
                'offering' => $slot->offering_id,
                'starts_at' => $slot->starts_at->toIso8601String(),
                'capacity' => $slot->capacity,
            ],
        ]);
    }
}
