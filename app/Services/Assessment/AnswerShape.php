<?php

namespace App\Services\Assessment;

use App\Enums\Assessment\QuestionKind;
use App\Models\AttemptQuestion;
use Illuminate\Validation\ValidationException;

class AnswerShape
{
    public function validate(AttemptQuestion $question, mixed $answer): string|array|null
    {
        if ($question->version->kind === QuestionKind::Matching) {
            return $this->matching($question, $answer);
        }

        if (is_array($answer)) {
            return $this->gaps($question, $answer);
        }

        if ($answer !== null && ! is_string($answer)) {
            throw ValidationException::withMessages(['answer' => 'The answer must be text.']);
        }

        if ($question->version->kind->hasChoices() && $answer !== null) {
            $choices = $question->option_order ?: $question->version->options;
            abort_unless(in_array($answer, $choices, true), 422, 'Select a valid choice.');
        }

        return $answer;
    }

    /**
     * A gap-fill answer is one entry per gap, keyed by the marker the question was authored with. A legacy
     * version carries no gap list and stays a single free-text answer, so it never reaches this map.
     *
     * @param  array<array-key, mixed>  $answer
     * @return array<array-key, mixed>
     */
    private function gaps(AttemptQuestion $question, array $answer): array
    {
        $slots = array_column($question->version->marking_key['gaps'] ?? [], 'slot');
        abort_unless($slots !== [], 422, 'This question takes a single text answer.');
        abort_unless(count($answer) <= count($slots), 422, 'The answer names more gaps than the question has.');

        foreach ($answer as $slot => $value) {
            abort_unless(
                is_string($slot) && is_string($value) && in_array($slot, $slots, true),
                422,
                'Each gap answer is keyed by the gap it fills.',
            );
        }

        return $answer;
    }

    private function matching(AttemptQuestion $question, mixed $answer): ?array
    {
        if ($answer === null || $answer === []) {
            return null;
        }

        $matching = $question->version->marking_key['matching'] ?? null;
        abort_unless($matching !== null, 422, 'Matching key is unavailable.');
        abort_unless(is_array($answer) && count($answer) <= count($matching['left']), 422, 'Invalid matching answer.');
        $left = array_column($matching['left'], 'id');
        $right = array_column($matching['right'], 'id');
        $used = [];
        foreach ($answer as $leftId => $rightId) {
            abort_unless(
                is_string($leftId) && is_string($rightId) && in_array($leftId, $left, true) && in_array($rightId, $right, true),
                422,
                'Matching answer contains an unknown item.',
            );
            abort_unless(! in_array($rightId, $used, true), 422, 'Each matching item can be used only once.');
            $used[] = $rightId;
        }

        return $answer;
    }
}
