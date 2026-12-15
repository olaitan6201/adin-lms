<?php

namespace Database\Factories;

use App\Enums\CalendarEventKind;
use App\Models\CalendarEvent;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<CalendarEvent> */
final class CalendarEventFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'title' => fake()->words(3, true),
            'kind' => fake()->randomElement(CalendarEventKind::recordable())->value,
            'starts_at' => CarbonImmutable::now()->addDays(fake()->numberBetween(1, 30))->setTime(9, 0),
            'reference' => strtoupper(fake()->bothify('??? ###')),
            'recorded_by' => User::factory(),
        ];
    }
}
