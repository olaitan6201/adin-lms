<?php

namespace App\Services\Quality;

use App\Enums\QualityCheckCode;
use App\Enums\QualityCheckState;

/**
 * One proved compliance fact: the rule, the subject it was proved against, the evidence
 * sentence behind it and the person accountable when it does not hold.
 */
final readonly class CheckRow
{
    public function __construct(
        public QualityCheckCode $code,
        public QualityCheckState $state,
        public string $subjectKey,
        public string $courseLabel,
        public string $evidence,
        public ?string $ownerId = null,
    ) {}
}
