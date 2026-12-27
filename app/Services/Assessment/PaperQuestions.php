<?php

namespace App\Services\Assessment;

use App\Models\QuestionBank;
use App\Models\QuestionVersion;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Collection;

/**
 * The questions a sitting's author may put on a paper: the newest state of every question held by the banks
 * they picked, of the course the sitting belongs to. Both CBT desks read this list.
 *
 * The list is the palette rather than the paper. Nothing here decides marks, order or how many questions a
 * sitting asks; the author chooses those, and {@see ChosenPaper} writes what they
 * chose. The ceiling keeps a paper inside the length the desk and the exchange package carry.
 */
final class PaperQuestions
{
    /** The longest paper the desk lists, matching the slot ceiling of a sitting. */
    private const LIMIT = 200;

    public function __construct(private readonly PrivateFigures $figures) {}

    /**
     * @param  list<string>  $bankIds
     * @return array{questions: list<array{id: string, prompt: string, kind: string, bank: string, bankId: string}>, truncated: bool}
     */
    public function list(string $courseId, array $bankIds): array
    {
        $banks = QuestionBank::query()
            ->where('course_id', $courseId)
            ->whereIn('id', array_values(array_unique($bankIds)))
            ->orderBy('topic')
            ->pluck('topic', 'id');

        if ($banks->isEmpty()) {
            return ['questions' => [], 'truncated' => false];
        }

        $versions = $this->latest($banks);

        return [
            'questions' => $versions->take(self::LIMIT)->map(fn (QuestionVersion $version): array => [
                'id' => (string) $version->question_id,
                'prompt' => $this->figures->signed($version->prompt),
                'kind' => $version->kind->value,
                'bank' => (string) $banks[$version->question->bank_id],
                'bankId' => (string) $version->question->bank_id,
            ])->all(),
            'truncated' => $versions->count() > self::LIMIT,
        ];
    }

    /**
     * The newest revision of each held question, in bank then prompt order so the list reads like the paper.
     *
     * @param  Collection<string, string>  $banks
     * @return Collection<int, QuestionVersion>
     */
    private function latest(Collection $banks): Collection
    {
        return QuestionVersion::query()
            ->whereIn('question_id', fn (QueryBuilder $held): mixed => $held->select('id')
                ->from('questions')
                ->whereIn('bank_id', $banks->keys()->all()))
            ->where('revision', fn (QueryBuilder $query) => $query->from('question_versions as latest')
                ->selectRaw('max(latest.revision)')
                ->whereColumn('latest.question_id', 'question_versions.question_id'))
            ->with('question:id,bank_id')
            ->get()
            ->sort(fn (QuestionVersion $first, QuestionVersion $second): int => [
                $banks[$first->question->bank_id],
                strip_tags((string) $first->prompt),
            ] <=> [
                $banks[$second->question->bank_id],
                strip_tags((string) $second->prompt),
            ])
            ->values();
    }
}
