<?php

namespace App\Services\Assessment;

use App\Enums\QuestionBankAccess;
use App\Models\QuestionVersion;
use App\Models\User;
use App\Policies\AssessmentItemPolicy;
use Illuminate\Support\Collection;

class QuestionBankBrowser
{
    public function __construct(
        private PrivateFigures $figures,
        private AssessmentItemPolicy $access,
        private ScheduledBanks $scheduled,
    ) {}

    /**
     * The latest revision of every question this reader may open on a course. A bank whose questions a
     * scheduled paper carries is marked frozen, because editing it would rewrite the paper that sitting already issued.
     */
    public function latest(User $reader, string $course): Collection
    {
        $officer = $this->access->examOfficer($reader);
        $versions = QuestionVersion::query()
            ->whereHas('question.bank', fn ($query) => $query->where('course_id', $course)
                ->when(! $officer, fn ($bank) => $bank->where('access', '!=', QuestionBankAccess::Restricted->value)))
            ->where('revision', fn ($query) => $query->from('question_versions as latest')
                ->selectRaw('max(latest.revision)')
                ->whereColumn('latest.question_id', 'question_versions.question_id'))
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
}
