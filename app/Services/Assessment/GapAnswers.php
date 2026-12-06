<?php

namespace App\Services\Assessment;

use Illuminate\Validation\ValidationException;

/**
 * A gap-fill question's accepted answers: one list per gap, keyed to the marker that gap carries.
 *
 * The count comes out of the prompt, never out of the editor's chip lists, so a chip list added or deleted
 * without the text agrees or the save is refused.
 */
class GapAnswers
{
    public function __construct(private readonly GapMarkers $markers) {}

    /**
     * @return list<array{slot: string, accepted: list<string>}>
     */
    public function store(string $prompt, mixed $lists): array
    {
        $slots = $this->markers->slots($prompt);

        if ($slots === []) {
            throw ValidationException::withMessages(['prompt' => 'Mark each gap in the question as {{a}}, {{b}}, …']);
        }

        $given = array_values((array) $lists);

        if (count($given) !== count($slots)) {
            throw ValidationException::withMessages(['gaps' => 'Give accepted answers for every gap in the question.']);
        }

        return array_map(fn (int $index): array => [
            'slot' => $slots[$index],
            'accepted' => TextList::of($given[$index], 'gaps', 'accepted answer', 1, GapMarkers::MAXIMUM),
        ], array_keys($slots));
    }

    /**
     * The positional payload lists the editor sends, read back from the stored rows.
     *
     * @return list<list<string>>
     */
    public function form(mixed $gaps): array
    {
        return array_values(array_map(
            fn ($gap): array => array_values((array) (is_array($gap) ? ($gap['accepted'] ?? []) : [])),
            (array) $gaps,
        ));
    }
}
