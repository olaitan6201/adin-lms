<?php

namespace App\Services\Assessment;

use Illuminate\Validation\ValidationException;

/**
 * A payload list of short text entries — choices, accepted answers, keywords.
 *
 * Every entry is trimmed and has to be distinct, because a duplicated choice or accepted answer makes the
 * mark ambiguous rather than merely untidy. The bounds are the ones the authoring form offers, and the
 * failing field is named so the message lands under the input that caused it.
 */
final class TextList
{
    /**
     * @return list<string>
     */
    public static function of(mixed $value, string $field, string $noun, int $minimum, int $maximum): array
    {
        $entries = [];
        foreach ((array) $value as $item) {
            $entry = trim((string) $item);

            if ($entry === '') {
                throw ValidationException::withMessages([$field => "Give every {$noun} some text."]);
            }

            if (in_array($entry, $entries, true)) {
                throw ValidationException::withMessages([$field => "Two {$noun} entries read the same."]);
            }

            $entries[] = $entry;
        }

        if (count($entries) < $minimum) {
            $least = $minimum === 1 ? "at least one {$noun}" : "at least {$minimum} {$noun}s";
            throw ValidationException::withMessages([$field => "Supply {$least}."]);
        }

        if (count($entries) > $maximum) {
            throw ValidationException::withMessages([$field => "Supply at most {$maximum} {$noun}s."]);
        }

        return $entries;
    }
}
