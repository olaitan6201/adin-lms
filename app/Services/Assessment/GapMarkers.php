<?php

namespace App\Services\Assessment;

use Illuminate\Validation\ValidationException;

/**
 * The gaps a gap-fill question declares in its own text: {{a}}, {{b}}, … a single lowercase letter each,
 * used once, running consecutively from `a` and no more than ten deep.
 *
 * The submitted markdown is the authority on how many gaps a question has. The editor draws one chip list
 * per marker it can see, and this derivation decides whether the accepted answers agree with it.
 */
class GapMarkers
{
    public const MAXIMUM = 10;

    private const DECLARED = '/\{\{[^{}]*\}\}/';

    private const LETTER = '/^\{\{([a-z])\}\}$/';

    /**
     * The slot letters, in the order the accepted answers are listed.
     *
     * @return list<string>
     */
    public function slots(string $prompt): array
    {
        preg_match_all(self::DECLARED, $prompt, $declared);
        $letters = array_map(fn (string $marker): string => $this->letter($marker), $declared[0]);
        sort($letters);
        $slots = array_values(array_unique($letters));

        if (count($slots) !== count($letters)) {
            throw ValidationException::withMessages(['prompt' => 'Give every gap its own marker.']);
        }

        if (count($slots) > self::MAXIMUM) {
            throw ValidationException::withMessages(['prompt' => 'A question carries at most ten gaps.']);
        }

        if ($slots !== ($slots === [] ? [] : range('a', chr(ord('a') + count($slots) - 1)))) {
            throw ValidationException::withMessages(['prompt' => 'Number the gaps consecutively from {{a}}.']);
        }

        return $slots;
    }

    private function letter(string $marker): string
    {
        if (preg_match(self::LETTER, $marker, $found) !== 1) {
            throw ValidationException::withMessages([
                'prompt' => 'Write each gap marker as {{a}}, {{b}}, … with one lowercase letter.',
            ]);
        }

        return $found[1];
    }
}
