<?php

namespace App\Services\Learning\Conferencing;

use App\Enums\Learning\MeetingProvider;
use App\Http\Requests\Admin\ScheduleClassRequest;
use App\Models\ClassSession;
use Carbon\CarbonImmutable;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Turns the requested provider into the room this portal will persist. Jitsi
 * and Daily rooms are minted here; Meet, Zoom and custom links are typed by
 * the officer and accepted only from their provider host.
 */
final class ClassroomMeeting
{
    public function __construct(private DailyRooms $daily) {}

    /** @return array{provider: string|null, meeting_room: string|null, meeting_url: string|null} */
    public function resolve(ScheduleClassRequest $request, ?ClassSession $session): array
    {
        if ($request->boolean('clearMeetingLink')) {
            return ['provider' => null, 'meeting_room' => null, 'meeting_url' => null];
        }

        $provider = $request->enum('meetingProvider', MeetingProvider::class);
        if ($provider === null) {
            return $this->unchanged($request, $session);
        }

        [$starts, $ends] = $request->times();

        return match ($provider) {
            MeetingProvider::Jitsi => $this->jitsi($session),
            MeetingProvider::Daily => $this->dailyRoom($session, $starts, $ends),
            default => $this->linked($provider, $request, $session),
        };
    }

    /**
     * Read shape shared by the admin desk and the learner classroom.
     *
     * @return array{provider: string|null, label: string, embeddable: bool, embedUrl: string|null, joinUrl: string|null, configured: bool}|null
     */
    public function view(?MeetingProvider $provider, ?string $url): ?array
    {
        if ($provider === null && $url === null) {
            return null;
        }

        $configured = $provider !== MeetingProvider::Daily || $this->daily->configured();
        $embeddable = $provider?->embeddable() === true && $configured;

        return [
            'provider' => $provider?->value,
            'label' => $provider?->label() ?? MeetingProvider::Custom->label(),
            'embeddable' => $embeddable,
            'embedUrl' => $embeddable ? $url : null,
            'joinUrl' => $url,
            'configured' => $configured,
        ];
    }

    /** @return array{provider: string|null, meeting_room: string|null, meeting_url: string|null} */
    private function unchanged(ScheduleClassRequest $request, ?ClassSession $session): array
    {
        $link = trim((string) $request->validated('meetingLink'));
        if ($link !== '') {
            return ['provider' => MeetingProvider::Custom->value, 'meeting_room' => null, 'meeting_url' => $link];
        }

        return [
            'provider' => $session?->meeting_provider?->value,
            'meeting_room' => $session?->meeting_room,
            'meeting_url' => $session?->meeting_url,
        ];
    }

    /** @return array{provider: string, meeting_room: string, meeting_url: string} */
    private function jitsi(?ClassSession $session): array
    {
        $reuse = $session?->meeting_provider === MeetingProvider::Jitsi && filled($session->meeting_room);
        $room = $reuse ? (string) $session->meeting_room : $this->room();
        $domain = trim((string) config('learning.conferencing.jitsi.domain'), '/');

        return [
            'provider' => MeetingProvider::Jitsi->value,
            'meeting_room' => $room,
            'meeting_url' => 'https://'.$domain.'/'.$room,
        ];
    }

    /** @return array{provider: string, meeting_room: string, meeting_url: string} */
    private function dailyRoom(?ClassSession $session, CarbonImmutable $starts, CarbonImmutable $ends): array
    {
        if (! $this->daily->configured()) {
            throw ValidationException::withMessages([
                'meetingProvider' => 'Daily is not configured for this institution. Choose another provider.',
            ]);
        }

        $reuse = $session?->meeting_provider === MeetingProvider::Daily && filled($session->meeting_room);
        $room = $reuse ? (string) $session->meeting_room : $this->room();
        $url = $reuse
            ? $this->daily->extend($room, $starts, $ends)
            : $this->daily->create($room, $starts, $ends);

        return ['provider' => MeetingProvider::Daily->value, 'meeting_room' => $room, 'meeting_url' => $url];
    }

    /** @return array{provider: string, meeting_room: null, meeting_url: string} */
    private function linked(MeetingProvider $provider, ScheduleClassRequest $request, ?ClassSession $session): array
    {
        $link = trim((string) $request->validated('meetingLink'));
        if ($link === '' && $session?->meeting_provider === $provider && $session->meeting_url !== null) {
            return ['provider' => $provider->value, 'meeting_room' => null, 'meeting_url' => $session->meeting_url];
        }
        if ($link === '') {
            throw ValidationException::withMessages([
                'meetingLink' => 'Add the '.$provider->label().' link for this class.',
            ]);
        }

        return ['provider' => $provider->value, 'meeting_room' => null, 'meeting_url' => $link];
    }

    private function room(): string
    {
        return 'adin-'.strtolower((string) Str::ulid());
    }
}
