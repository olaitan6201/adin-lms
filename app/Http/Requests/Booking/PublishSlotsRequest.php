<?php

namespace App\Http\Requests\Booking;

use App\Enums\Learning\MeetingProvider;
use App\Policies\BookingPolicy;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Publishes the times a lecturer is willing to sit down for. Each entry in `times` is a date and hour
 * the lecturer chose: nothing here expands a rule into dates, so twelve Tuesday mornings are still
 * twelve explicit entries.
 */
class PublishSlotsRequest extends FormRequest
{
    private const PROVIDERS = [MeetingProvider::Jitsi, MeetingProvider::Meet, MeetingProvider::Zoom, MeetingProvider::Custom];

    public function authorize(BookingPolicy $policy): bool
    {
        return $policy->publish($this->user());
    }

    public function rules(): array
    {
        return [
            'topic' => 'required|string|max:191',
            'brief' => 'nullable|string|max:4000',
            'offering' => ['nullable', 'uuid', 'exists:offerings,id'],
            'times' => ['required', 'array', 'min:1', 'max:12', $this->future()],
            'times.*.date' => 'required|date_format:Y-m-d',
            'times.*.start' => 'required|date_format:H:i',
            'duration' => 'required|integer|in:15,30,45,60,90',
            'capacity' => 'required|integer|min:1|max:20',
            'meetingProvider' => ['sometimes', 'nullable', Rule::enum(MeetingProvider::class)->only(self::PROVIDERS)],
            'meetingLink' => ['nullable', 'url:https', 'max:2048', $this->providerHost()],
        ];
    }

    /**
     * The columns and instants the publisher stores, with the meeting link resolved to a room.
     *
     * @return array{topic: string, brief: string|null, offering_id: string|null, duration: int, capacity: int, starts: list<CarbonImmutable>, meeting_provider: MeetingProvider|null, meeting_link: string|null}
     */
    public function payload(): array
    {
        $provider = MeetingProvider::tryFrom((string) $this->validated('meetingProvider'));

        return [
            'topic' => $this->validated('topic'),
            'brief' => $this->validated('brief'),
            'offering_id' => $this->validated('offering'),
            'duration' => (int) $this->validated('duration'),
            'capacity' => (int) $this->validated('capacity'),
            'starts' => $this->starts(),
            'meeting_provider' => $provider,
            'meeting_link' => $provider?->linked() ? trim((string) $this->validated('meetingLink')) : null,
        ];
    }

    /**
     * Each chosen time in the portal's zone. A duration the portal cannot hold is refused before an
     * insert, so the end of a slot is always the start plus the length the board advertises.
     *
     * @return list<CarbonImmutable>
     */
    public function starts(): array
    {
        return array_values(array_filter(array_map(
            fn (array $time): ?CarbonImmutable => $this->instant($time),
            $this->validated('times'),
        )));
    }

    /** @param  array{date?: string, start?: string}  $time */
    private function instant(array $time): ?CarbonImmutable
    {
        if (! isset($time['date'], $time['start'])) {
            return null;
        }

        return CarbonImmutable::parse($time['date'].' '.$time['start'], config('app.timezone'));
    }

    private function future(): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail): void {
            foreach ((array) $value as $index => $time) {
                $start = is_array($time) ? $this->instant($time) : null;

                if ($start !== null && ! $start->isFuture()) {
                    $fail('Time '.((int) $index + 1).' has already begun. Choose a time in the future.');
                }
            }
        };
    }

    /** Mirrors the classroom's rule: a linked provider only accepts its own host. */
    private function providerHost(): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail): void {
            $host = strtolower((string) parse_url((string) $value, PHP_URL_HOST));

            if ($this->input('meetingProvider') === MeetingProvider::Meet->value && $host !== 'meet.google.com') {
                $fail('Use a Google Meet link from meet.google.com.');

                return;
            }

            if ($this->input('meetingProvider') === MeetingProvider::Zoom->value
                && $host !== 'zoom.us'
                && ! str_ends_with($host, '.zoom.us')) {
                $fail('Use a Zoom link from zoom.us.');
            }
        };
    }
}
