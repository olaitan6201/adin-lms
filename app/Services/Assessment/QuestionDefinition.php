<?php

namespace App\Services\Assessment;

use App\Enums\Assessment\QuestionKind;
use App\Models\QuestionVersion;

/**
 * Maps the CBT authoring payload to the stored question version and back again.
 *
 * The payload keys are kind, prompt, options, accepted, gaps, matching, guide and keywords, and form()
 * answers with the same keys so the revise editor posts back what it was given. Each kind's own shape
 * lives with that kind — ChoiceAnswers, GapAnswers, MatchingPairs — and this class decides which of them
 * a payload belongs to and what the version ends up holding.
 */
class QuestionDefinition
{
    public function __construct(
        private readonly ChoiceAnswers $choices,
        private readonly GapAnswers $gaps,
        private readonly MatchingPairs $pairs,
        private readonly PrivateFigures $figures,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     * @return array{kind: string, prompt: string, options: list<string>, marking_key: array<string, mixed>}
     */
    public function fromInput(array $data): array
    {
        $kind = QuestionKind::from((string) $data['kind']);
        $prompt = $this->figures->canonical(trim((string) $data['prompt']));
        $options = $this->choices->stored($kind, $data);

        return [
            'kind' => $kind->value,
            'prompt' => $prompt,
            'options' => $options,
            'marking_key' => $this->key($kind, $data, $prompt, $options),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function form(QuestionVersion $version): array
    {
        $key = $version->marking_key ?? [];

        return [
            'kind' => $version->kind->value,
            'prompt' => $this->figures->signed($version->prompt),
            'options' => $version->kind === QuestionKind::MultipleChoice ? array_values($version->options ?? []) : [],
            'accepted' => $this->choices->form($version->kind, $key),
            'gaps' => $this->gaps->form($key['gaps'] ?? []),
            'matching' => $this->pairs->form($key['matching'] ?? null),
            'guide' => $this->figures->signed($key['guide'] ?? ''),
            'keywords' => array_values($key['keywords'] ?? []),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function preview(QuestionVersion $version): array
    {
        $key = $version->marking_key ?? [];
        $key['guide'] = $this->figures->signed($key['guide'] ?? '');

        return $this->form($version) + [
            'id' => $version->id,
            'question_id' => $version->question_id,
            'revision' => $version->revision,
            'marking_key' => $key,
        ];
    }

    /**
     * @return array{left: list<array{id: string, label: string}>, right: list<array{id: string, label: string}>, pairs: array<string, string>}|null
     */
    public function matching(QuestionVersion $version): ?array
    {
        return $version->marking_key['matching'] ?? null;
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  list<string>  $options
     * @return array<string, mixed>
     */
    private function key(QuestionKind $kind, array $data, string $prompt, array $options): array
    {
        if ($kind === QuestionKind::Matching) {
            return ['accepted' => [], 'matching' => $this->pairs->store($data['matching'] ?? null)];
        }

        if ($kind === QuestionKind::GapFill) {
            return ['gaps' => $this->gaps->store($prompt, $data['gaps'] ?? null)] + $this->guide($data);
        }

        return ['accepted' => $this->choices->accepted($kind, $data, $options)] + $this->guide($data);
    }

    /**
     * The marking guide and its keywords, which the prose kinds and the objective kinds both carry.
     *
     * @param  array<string, mixed>  $data
     * @return array{guide: string, keywords: list<string>}
     */
    private function guide(array $data): array
    {
        return [
            'guide' => $this->figures->canonical(trim((string) ($data['guide'] ?? ''))),
            'keywords' => TextList::of($data['keywords'] ?? null, 'keywords', 'keyword', 0, 20),
        ];
    }
}
