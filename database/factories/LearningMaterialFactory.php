<?php

namespace Database\Factories;

use App\Models\LearningMaterial;
use App\Models\Module;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<LearningMaterial> */
class LearningMaterialFactory extends Factory
{
    public function definition(): array
    {
        return [
            'module_id' => Module::factory(),
            'title' => fake()->sentence(3),
            'download_allowed' => true,
        ];
    }

    /** Withheld from learners: the flag LearningPolicy::released reads. */
    public function restricted(): static
    {
        return $this->state(fn (): array => ['restrictions' => ['restricted']]);
    }

    /** A timed release window that has not opened yet. */
    public function scheduled(): static
    {
        return $this->state(fn (): array => [
            'opens_at' => now()->addWeek(),
            'closes_at' => now()->addWeeks(2),
        ]);
    }
}
