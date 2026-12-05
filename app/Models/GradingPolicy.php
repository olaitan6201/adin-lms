<?php

namespace App\Models;

use App\Enums\Assessment\RoundingRule;

class GradingPolicy extends DomainModel
{
    protected $table = 'grading_policies';

    protected function casts(): array
    {
        return ['rounding_rule' => RoundingRule::class, 'scale_versions' => 'array'];
    }
}
