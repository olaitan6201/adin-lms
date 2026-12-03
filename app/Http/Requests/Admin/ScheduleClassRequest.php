<?php

namespace App\Http\Requests\Admin;

use App\Enums\Learning\ClassAnnouncementAudience;
use App\Enums\Learning\ClassStatus;
use App\Models\ClassSession;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class ScheduleClassRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('manage-delivery-links') === true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'offering' => ['required', 'string', 'exists:offerings,external_offering_id'],
            'title' => ['required', 'string', 'max:191'],
            'date' => ['required', 'date_format:Y-m-d'],
            'start' => ['required', 'date_format:H:i'],
            'duration' => ['required', 'in:60 min,90 min,120 min'],
            'meetingLink' => ['nullable', 'url:https', 'max:2048'],
            'clearMeetingLink' => ['sometimes', 'boolean'],
            'announcement' => ['sometimes', Rule::enum(ClassAnnouncementAudience::class)],
            'status' => ['sometimes', Rule::enum(ClassStatus::class)],
            'recordingMaterialId' => ['sometimes', 'nullable', 'uuid'],
        ];
    }

    public function offeringId(): string
    {
        return (string) $this->validated('offering');
    }

    /** @return array{title: string, starts_at: string, ends_at: string, meeting_url: string|null, status: string, recording_material_id: string|null} */
    public function payload(?ClassSession $session = null): array
    {
        $starts = CarbonImmutable::parse(
            $this->validated('date').' '.$this->validated('start'),
            config('app.timezone'),
        );
        $minutes = (int) explode(' ', $this->validated('duration'))[0];
        $link = trim((string) $this->validated('meetingLink'));

        return [
            'title' => $this->validated('title'),
            'starts_at' => $starts->toIso8601String(),
            'ends_at' => $starts->addMinutes($minutes)->toIso8601String(),
            'meeting_url' => $this->boolean('clearMeetingLink') ? null : ($link !== '' ? $link : $session?->meeting_url),
            'status' => $this->validated('status', ($session?->status ?? ClassStatus::Scheduled)->value),
            'recording_material_id' => $this->validated('recordingMaterialId', $session?->recording_material_id),
        ];
    }
}
