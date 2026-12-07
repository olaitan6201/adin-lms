<?php

namespace App\Services\Assessment;

use App\Models\Question;
use App\Models\QuestionBank;
use App\Models\QuestionVersion;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Reuses a paper: every question a bank holds is filed into a new bank beside it on the same course, each as
 * its first revision of its latest state. The source keeps its own rows, so a sitting already built on it
 * is untouched and its paper still reproduces.
 */
final class CopyQuestionBank
{
    public function run(QuestionBank $source, string $courseId, string $title): QuestionBank
    {
        return DB::transaction(function () use ($source, $courseId, $title): QuestionBank {
            $bank = QuestionBank::forceCreate([
                'course_id' => $courseId,
                'topic' => trim($title),
                'access' => $source->access,
            ]);

            foreach ($this->latestVersions($source) as $version) {
                $question = Question::forceCreate(['bank_id' => $bank->id]);
                QuestionVersion::forceCreate([
                    'question_id' => $question->id,
                    'revision' => 1,
                    'kind' => $version->kind,
                    'prompt' => $version->prompt,
                    'options' => $version->options,
                    'marking_key' => $version->marking_key,
                ]);
            }

            return $bank;
        });
    }

    /**
     * The current state of each question, so a bank revised several times copies its answers once.
     *
     * @return Collection<int, QuestionVersion>
     */
    private function latestVersions(QuestionBank $source): Collection
    {
        $questionIds = Question::where('bank_id', $source->id)->pluck('id');

        return QuestionVersion::query()
            ->whereIn('question_id', $questionIds)
            ->where('revision', fn ($query) => $query->from('question_versions as latest')
                ->selectRaw('max(latest.revision)')
                ->whereColumn('latest.question_id', 'question_versions.question_id'))
            ->orderBy('question_id')
            ->get();
    }
}
