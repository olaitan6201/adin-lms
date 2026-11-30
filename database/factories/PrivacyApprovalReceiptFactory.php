<?php

namespace Database\Factories;

use App\Enums\PrivacyOperation;
use App\Models\PrivacyApprovalReceipt;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<PrivacyApprovalReceipt> */
class PrivacyApprovalReceiptFactory extends Factory
{
    protected $model = PrivacyApprovalReceipt::class;

    public function definition(): array
    {
        return [
            'subject_id' => User::factory(),
            'operation' => fake()->randomElement(PrivacyOperation::cases())->value,
            'reference' => 'CASE-'.strtoupper(fake()->unique()->bothify('??##??')),
            'recorded_by' => User::factory(),
            'recorded_at' => now(),
            'retention_days' => null,
            'executed_by' => null,
            'executed_at' => null,
        ];
    }
}
