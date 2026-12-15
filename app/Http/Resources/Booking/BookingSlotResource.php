<?php

namespace App\Http\Resources\Booking;

use App\Models\BookingSlot;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A published time. Shown to a learner as something they can ask for and to its owner as a slot they
 * are running. Enum wire values cross here; the page never maps a state or a badge tone itself.
 */
class BookingSlotResource extends JsonResource
{
    /**
     * @param  array{provider: string|null, label: string, embeddable: bool, embedUrl: string|null, joinUrl: string|null, configured: bool}|null  $meeting
     */
    public function __construct(
        BookingSlot $resource,
        protected bool $managed = false,
        protected ?array $meeting = null,
        protected ?string $requestUrl = null,
    ) {
        parent::__construct($resource);
    }

    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $starts = $this->starts_at->timezone(config('app.timezone'));
        $taken = (int) $this->seats_count;

        return [
            'id' => $this->id,
            'topic' => $this->topic,
            'brief' => $this->brief,
            'lecturer' => $this->managed ? null : $this->lecturer?->user?->full_name,
            'department' => $this->managed ? null : $this->lecturer?->department?->name,
            'course' => $this->offering === null ? null : $this->courseLabel(),
            'date' => $starts->format('D d M Y'),
            'time' => $starts->format('H:i'),
            'until' => $this->ends_at->timezone(config('app.timezone'))->format('H:i'),
            'duration' => (int) $this->duration_minutes,
            'iso' => $starts->toIso8601String(),
            'capacity' => (int) $this->capacity,
            'seatsTaken' => $taken,
            'seatsFree' => max(0, (int) $this->capacity - $taken),
            'state' => $this->offerState(),
            'meeting' => $this->meeting,
            'withdrawUrl' => $this->managed
                ? route('lecturer.availability.withdraw', ['slot' => $this->id], absolute: false)
                : null,
            'requestUrl' => $this->managed ? null : $this->requestUrl,
        ];
    }

    /**
     * Whether the board may still offer this time, read from the same rule the write path checks so a
     * card never advertises a slot the request endpoint would refuse.
     */
    private function offerState(): string
    {
        if ($this->withdrawn_at !== null) {
            return 'closed';
        }

        if (! $this->starts_at->isFuture()) {
            return 'past';
        }

        return (int) $this->capacity - (int) $this->seats_count > 0 ? 'open' : 'full';
    }

    /** The same short course reference every other desk row prints. */
    private function courseLabel(): string
    {
        return $this->offering->curriculumCourse?->course?->code ?? (string) $this->offering->external_offering_id;
    }
}
