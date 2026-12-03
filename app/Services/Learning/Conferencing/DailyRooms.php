<?php

namespace App\Services\Learning\Conferencing;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Creates and extends public Daily rooms with the institution's API key. The
 * outbound base URL comes from configuration only, never from user input.
 */
final class DailyRooms
{
    public function configured(): bool
    {
        return filled(config('learning.conferencing.daily.domain'))
            && filled(config('learning.conferencing.daily.api_key'));
    }

    public function create(string $room, CarbonImmutable $starts, CarbonImmutable $ends): string
    {
        return $this->url($this->send('/rooms', [
            'name' => $room,
            'privacy' => 'public',
            'properties' => $this->properties($starts, $ends),
        ]), $room);
    }

    public function extend(string $room, CarbonImmutable $starts, CarbonImmutable $ends): string
    {
        return $this->url($this->send('/rooms/'.rawurlencode($room), [
            'properties' => $this->properties($starts, $ends),
        ]), $room);
    }

    /** @return array{nbf: int, exp: int, eject_at_room_exp: bool} */
    private function properties(CarbonImmutable $starts, CarbonImmutable $ends): array
    {
        return [
            'nbf' => $starts->subMinutes(15)->getTimestamp(),
            'exp' => $ends->addHour()->getTimestamp(),
            'eject_at_room_exp' => true,
        ];
    }

    /** @param array<string, mixed> $payload
     *  @return array<string, mixed> */
    private function send(string $path, array $payload): array
    {
        $base = rtrim((string) config('learning.conferencing.daily.api_base'), '/');

        try {
            $response = Http::baseUrl($base)
                ->withToken((string) config('learning.conferencing.daily.api_key'))
                ->acceptJson()
                ->timeout(8)
                ->retry(2, 200, throw: false)
                ->post($path, $payload);
        } catch (Throwable) {
            throw $this->failure();
        }

        if (! $response->successful()) {
            throw $this->failure();
        }

        return (array) $response->json();
    }

    /** @param array<string, mixed> $body */
    private function url(array $body, string $room): string
    {
        $url = $body['url'] ?? null;
        if (is_string($url) && $url !== '') {
            return $url;
        }

        $domain = trim((string) config('learning.conferencing.daily.domain'), '/');

        return 'https://'.$domain.'/'.$room;
    }

    private function failure(): ValidationException
    {
        return ValidationException::withMessages([
            'meetingProvider' => 'Daily could not create the meeting room. Try again or choose another provider.',
        ]);
    }
}
