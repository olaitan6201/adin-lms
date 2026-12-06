<?php

namespace App\Services\Assessment;

use App\Models\AttemptQuestion;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;

/**
 * What a fill-the-gap answer earns.
 *
 * Each gap carries a list of accepted answers and is worth an equal share of the question's points, so a
 * candidate with half the gaps right gets half the mark. The share is taken once, through BigDecimal and the
 * examination's rounding policy, exactly as a matching question's is.
 */
class GapFillCredit
{
    public function __construct(private readonly MatchingCredit $legacy) {}

    public function award(AttemptQuestion $question, mixed $answer, RoundingMode $rounding): string
    {
        $gaps = $question->version->marking_key['gaps'] ?? null;

        if (! is_array($gaps) || $gaps === []) {
            return $this->legacy->award($question, $answer, $rounding);
        }

        if (! is_array($answer)) {
            return '0';
        }

        $correct = 0;
        foreach ($gaps as $gap) {
            if ($this->isAccepted($answer[$gap['slot'] ?? ''] ?? null, $gap['accepted'] ?? [])) {
                $correct++;
            }
        }

        if ($correct === 0) {
            return '0';
        }

        return BigDecimal::of($correct)
            ->multipliedBy((string) $question->possible_points)
            ->dividedBy(count($gaps), 8, $rounding)
            ->toScale(8, $rounding)
            ->toString();
    }

    private function isAccepted(mixed $given, mixed $accepted): bool
    {
        if (! is_string($given) || ! is_array($accepted)) {
            return false;
        }

        $text = $this->normalise($given);

        return $text !== '' && in_array($text, array_map($this->normalise(...), $accepted), true);
    }

    private function normalise(mixed $value): string
    {
        return is_string($value) ? mb_strtolower(trim($value)) : '';
    }
}
