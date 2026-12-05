<?php

namespace App\Services\Admin;

use Carbon\CarbonImmutable;

/**
 * The starting values a desk schedules a sitting with: one tomorrow, two hours wide, one attempt.
 */
final class CbtDeskDefaults
{
    /** @return array<string, mixed> */
    public static function read(): array
    {
        $opens = CarbonImmutable::now()->utc()->addDay();

        return [
            'durationSeconds' => 3600,
            'maxAttempts' => 1,
            'opensAt' => $opens->format('Y-m-d\TH:i'),
            'closesAt' => $opens->addHours(2)->format('Y-m-d\TH:i'),
        ];
    }
}
