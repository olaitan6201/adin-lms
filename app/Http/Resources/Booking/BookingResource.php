<?php

namespace App\Http\Resources\Booking;

use App\Enums\BookingState;
use App\Models\Booking;
use App\Models\Offering;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * One learner's request for a slot. Read by the learner who filed it and by the lecturer who owns the
 * slot; the two views differ only in whose name is shown and which actions are offered.
 */
class BookingResource extends JsonResource
{
    /**
     * @param  array{provider: string|null, label: string, embeddable: bool, embedUrl: string|null, joinUrl: string|null, configured: bool}|null  $meeting
     */
    public function __construct(
        Booking $resource,
        protected bool $managed = false,
        protected ?array $meeting = null,
    ) {
        parent::__construct($resource);
    }

    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $slot = $this->slot;
        $starts = $slot->starts_at->timezone(config('app.timezone'));
        $confirmed = $this->state === BookingState::Confirmed;

        return [
            'id' => $this->id,
            'slotId' => $this->slot_id,
            'state' => $this->state->value,
            'label' => $this->state->label(),
            'tone' => $this->state->tone(),
            'holdsSeat' => $this->state->holdsSeat(),
            'purpose' => $this->purpose,
            'decisionNote' => $this->decision_note,
            'topic' => $slot->topic,
            'course' => $slot->offering === null ? null : $this->courseLabel($slot->offering),
            'lecturer' => $slot->lecturer?->user?->full_name,
            'student' => $this->managed ? $this->studentLabel() : null,
            'date' => $starts->format('D d M Y'),
            'time' => $starts->format('H:i'),
            'until' => $slot->ends_at->timezone(config('app.timezone'))->format('H:i'),
            'iso' => $starts->toIso8601String(),
            'decidedAt' => $this->decided_at?->timezone(config('app.timezone'))->format('D d M Y, H:i'),
            'decidedBy' => $this->when($this->managed, fn (): ?string => $this->decidedBy?->full_name),
            'joinUrl' => ($this->managed || $confirmed) ? $this->meeting['joinUrl'] ?? null : null,
            'meeting' => $this->meeting,
            'decideUrl' => $this->managed
                ? route('lecturer.availability.decide', ['booking' => $this->id], absolute: false)
                : null,
            'cancelUrl' => $this->managed ? null : route('student.bookings.cancel', ['booking' => $this->id], absolute: false),
        ];
    }

    private function studentLabel(): string
    {
        $name = $this->student?->user?->full_name ?? $this->student?->source_name ?? 'Learner';
        $matric = $this->student?->matric_number;

        return $matric === null ? $name : $name.' · '.$matric;
    }

    /** The same short course reference every other desk row prints. */
    private function courseLabel(Offering $offering): string
    {
        return $offering->curriculumCourse?->course?->code ?? (string) $offering->external_offering_id;
    }
}
