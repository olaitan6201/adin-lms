<?php

namespace App\Services\Assessment;

use App\Enums\Assessment\QuestionKind;
use Illuminate\Validation\ValidationException;

/**
 * The two choice kinds: multiple choice names its own options, true or false takes none and is stored as
 * `["True","False"]` so the paper still draws radios. Each stores exactly one accepted answer, and the
 * accepted answer has to be a choice the question actually offers.
 */
class ChoiceAnswers
{
    private const BOOLEAN = ['True', 'False'];

    /**
     * The `options` column.
     *
     * @param  array<string, mixed>  $data
     * @return list<string>
     */
    public function stored(QuestionKind $kind, array $data): array
    {
        if ($kind === QuestionKind::TrueFalse) {
            return self::BOOLEAN;
        }

        if ($kind !== QuestionKind::MultipleChoice) {
            return [];
        }

        return TextList::of($data['options'] ?? null, 'options', 'choice', 2, 10);
    }

    /**
     * The `marking_key.accepted` column.
     *
     * @param  array<string, mixed>  $data
     * @param  list<string>  $options
     * @return list<string>
     */
    public function accepted(QuestionKind $kind, array $data, array $options): array
    {
        $value = trim((string) ($data['accepted'] ?? ''));

        if ($kind === QuestionKind::TrueFalse) {
            return [$this->boolean($value)];
        }

        if ($kind !== QuestionKind::MultipleChoice) {
            return [];
        }

        if ($value === '' || ! in_array($value, $options, true)) {
            throw ValidationException::withMessages(['accepted' => 'Choose the accepted answer from the choices.']);
        }

        return [$value];
    }

    /** The single accepted answer the revise editor selects. */
    public function form(QuestionKind $kind, array $key): string
    {
        return $kind->hasChoices() ? (string) ($key['accepted'][0] ?? '') : '';
    }

    private function boolean(string $value): string
    {
        foreach (self::BOOLEAN as $choice) {
            if (mb_strtolower($value) === mb_strtolower($choice)) {
                return $choice;
            }
        }

        throw ValidationException::withMessages(['accepted' => 'Select True or False.']);
    }
}
