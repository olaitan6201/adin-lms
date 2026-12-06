<?php

namespace App\Services\Assessment;

use App\Enums\QuestionBankAccess;
use App\Models\Question;
use App\Models\QuestionBank;
use App\Models\QuestionVersion;
use App\Models\User;
use App\Policies\AssessmentItemPolicy;
use App\Services\Lookups\LikeSearch;
use Illuminate\Support\Collection;

class QuestionBankBrowser
{
    public function __construct(
        private QuestionDefinition $definition,
        private PrivateFigures $figures,
        private AssessmentItemPolicy $access,
        private ScheduledBanks $scheduled,
    ) {}

    /**
     * The latest revision of every question this reader may open on a course. A bank a scheduled sitting
     * draws on is marked frozen, because editing it would rewrite the paper that sitting already issued.
     *
     * @param  array<string, mixed>  $filters
     */
    public function latest(User $reader, string $course, array $filters = []): Collection
    {
        $officer = $this->access->examOfficer($reader);
        $versions = QuestionVersion::query()
            ->whereHas('question.bank', fn ($query) => $query->where('course_id', $course)
                ->when(! $officer, fn ($bank) => $bank->where('access', '!=', QuestionBankAccess::Restricted->value)))
            ->where('revision', fn ($query) => $query->from('question_versions as latest')
                ->selectRaw('max(latest.revision)')
                ->whereColumn('latest.question_id', 'question_versions.question_id'))
            ->when($filters['q'] ?? null, fn ($query, $term) => LikeSearch::contains($query, 'prompt', $term))
            ->when($filters['kind'] ?? null, fn ($query, $kind) => $query->where('kind', $kind))
            ->when($filters['topic'] ?? null, fn ($query, $topic) => $query->whereHas(
                'question.bank',
                fn ($bank) => $bank->where('topic', $topic),
            ))
            ->with('question.bank')
            ->orderBy('question_versions.id')
            ->limit(200)
            ->get();
        $sittings = $this->scheduled->sittings($versions->pluck('question.bank_id')->unique()->all());

        return $versions->map(fn (QuestionVersion $version): array => [
            'id' => $version->id,
            'question_id' => $version->question_id,
            'topic' => $version->question->bank->topic,
            'kind' => $version->kind->value,
            'prompt' => $this->figures->signed($version->prompt),
            'revision' => $version->revision,
            'frozen' => ($sittings[$version->question->bank_id] ?? 0) > 0,
        ]);
    }

    public function topics(string $course): Collection
    {
        return QuestionBank::where('course_id', $course)
            ->orderBy('topic')
            ->pluck('topic');
    }

    public function findLatest(Question $question, string $course): QuestionVersion
    {
        return QuestionVersion::where('question_id', $question->id)
            ->whereHas('question.bank', fn ($query) => $query->where('course_id', $course))
            ->with('question.bank')
            ->orderByDesc('revision')
            ->firstOrFail();
    }

    public function detail(QuestionVersion $version): array
    {
        $bankId = $version->question->bank_id;

        return $this->definition->preview($version) + [
            'topic' => $version->question->bank->topic,
            'frozen' => ($this->scheduled->sittings([$bankId])[$bankId] ?? 0) > 0,
            'history' => QuestionVersion::where('question_id', $version->question_id)
                ->orderByDesc('revision')
                ->get(['id', 'revision', 'prompt'])
                ->map(fn (QuestionVersion $item): array => $item->only('id', 'revision') + [
                    'prompt' => $this->figures->signed($item->prompt),
                ]),
        ];
    }
}
