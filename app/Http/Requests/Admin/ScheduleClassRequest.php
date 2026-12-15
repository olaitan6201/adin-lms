<?php

namespace App\Http\Requests\Admin;

use App\Enums\Learning\ClassAnnouncementAudience;
use App\Enums\Learning\ClassStatus;
use App\Enums\Learning\MeetingProvider;
use App\Models\ClassSession;
use App\Services\Learning\ConcurrentEditGuard;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ScheduleClassRequest extends FormRequest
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
            'meetingProvider' => ['sometimes', 'nullable', Rule::enum(MeetingProvider::class)],
            'meetingLink' => ['nullable', 'url:https', 'max:2048', $this->providerHost()],
            'clearMeetingLink' => ['sometimes', 'boolean'],
            'announcement' => ['sometimes', Rule::enum(ClassAnnouncementAudience::class)],
            'status' => ['sometimes', Rule::enum(ClassStatus::class)],
            'recordingMaterialId' => ['sometimes', 'nullable', 'uuid'],
            'expected_revision' => 'nullable|integer|min:1',
        ];
    }

    public function offeringId(): string
    {
        return (string) $this->validated('offering');
    }

    /** @return array{0: CarbonImmutable, 1: CarbonImmutable} */
    public function times(): array
    {
        $starts = CarbonImmutable::parse(
            $this->validated('date').' '.$this->validated('start'),
            config('app.timezone'),
        );
        $minutes = (int) explode(' ', $this->validated('duration'))[0];

        return [$starts, $starts->addMinutes($minutes)];
    }

    /**
     * The columns the writer is asked to store, plus the concurrency token it must match before writing.
     *
     * @param  array{provider: string|null, meeting_room: string|null, meeting_url: string|null}  $meeting
     * @return array{title: string, starts_at: string, ends_at: string, meeting_url: string|null, meeting_provider: string|null, meeting_room: string|null, status: string, recording_material_id: string|null, expected_revision: int|null}
     */
    public function payload(array $meeting, ?ClassSession $session = null): array
    {
        [$starts, $ends] = $this->times();

        return [
            'title' => $this->validated('title'),
            'starts_at' => $starts->toIso8601String(),
            'ends_at' => $ends->toIso8601String(),
            'meeting_url' => $meeting['meeting_url'],
            'meeting_provider' => $meeting['provider'],
            'meeting_room' => $meeting['meeting_room'],
            'status' => $this->validated('status', ($session?->status ?? ClassStatus::Scheduled)->value),
            'recording_material_id' => $this->validated('recordingMaterialId', $session?->recording_material_id),
            'expected_revision' => ConcurrentEditGuard::token($this->validated('expected_revision')),
        ];
    }

    private function providerHost(): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail): void {
            $host = strtolower((string) parse_url((string) $value, PHP_URL_HOST));

            if ($this->input('meetingProvider') === 'meet' && $host !== 'meet.google.com') {
                $fail('Use a Google Meet link from meet.google.com.');

                return;
            }
            if (
                $this->input('meetingProvider') === 'zoom'
                && $host !== 'zoom.us'
                && ! str_ends_with($host, '.zoom.us')
            ) {
                $fail('Use a Zoom link from zoom.us.');
            }
        };
    }
}
