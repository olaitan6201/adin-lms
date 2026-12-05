<?php

namespace App\Services\Admin;

use App\Models\Question;
use App\Models\QuestionBank;
use App\Models\QuestionVersion;
use App\Services\Assessment\QuestionDefinition;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Question bank rows and the per-bank question list the admin CBT desk shows.
 */
final class CbtBankRows
{
    public function __construct(private QuestionDefinition $definition) {}

    /**
     * Rows for the banks an actor may see. A null course list is the unbounded desk; an empty list is nobody.
     *
     * @param  list<string>|null  $courseIds
     */
    public function rows(?array $courseIds = null, string $detailRoute = 'admin.cbt.banks.show'): array
    {
        $banks = QuestionBank::query()
            ->with('course:id,code', 'course.curriculumCourses:id,course_id,title')
            ->when($courseIds !== null, fn (Builder $query) => $query->whereIn('course_id', $courseIds))
            ->orderBy('topic')
            ->get();
        $versions = $this->latestVersions($banks->pluck('id')->all());

        return $banks->map(fn (QuestionBank $bank): array => [
            'id' => $bank->id,
            'topic' => $bank->topic,
            'course' => $bank->course?->code ?? 'No course code',
            'courseTitle' => $bank->course?->curriculumCourses->first()?->title ?? 'No curriculum course',
            'questions' => $versions->get($bank->id, collect())->count(),
            'types' => $versions->get($bank->id, collect())
                ->pluck('kind')
                ->unique()
                ->map(fn ($kind): string => $kind->value)
                ->implode(', '),
            'access' => $bank->access->value,
            'detail' => route($detailRoute, ['bank' => $bank->id], absolute: false),
        ])->all();
    }

    /**
     * A null update route withholds the marking key and the revision route from a reader who may not edit.
     *
     * @return array<string, mixed>
     */
    public function detail(QuestionBank $bank, ?string $updateRoute = 'admin.cbt.questions.update'): array
    {
        $bank->loadMissing('course:id,code');
        $versions = $this->latestVersions([$bank->id])->get($bank->id, collect());

        return [
            'id' => $bank->id,
            'topic' => $bank->topic,
            'course' => $bank->course?->code ?? 'No course code',
            'courseId' => $bank->course_id,
            'access' => $bank->access->value,
            'questions' => $versions->map(fn (QuestionVersion $version): array => $this->question(
                $version,
                $bank,
                $updateRoute,
            ))->all(),
        ];
    }

    /** @return array<string, mixed> */
    private function question(QuestionVersion $version, QuestionBank $bank, ?string $updateRoute): array
    {
        if ($updateRoute === null) {
            return [
                'id' => $version->question_id,
                'revision' => $version->revision,
                'kind' => $version->kind->value,
                'prompt' => $version->prompt,
            ];
        }

        return [
            'id' => $version->question_id,
            'revision' => $version->revision,
            'kind' => $version->kind->value,
            'prompt' => $version->prompt,
            'values' => $this->definition->form($version) + ['topic' => $bank->topic],
            'update' => route($updateRoute, ['question' => $version->question_id], absolute: false),
        ];
    }

    /**
     * @param  list<string>  $bankIds
     * @return Collection<string, Collection<int, QuestionVersion>>
     */
    private function latestVersions(array $bankIds): Collection
    {
        $questionIds = Question::whereIn('bank_id', $bankIds)->pluck('id');

        return QuestionVersion::query()
            ->whereIn('question_id', $questionIds)
            ->where('revision', fn ($query) => $query->from('question_versions as latest')
                ->selectRaw('max(latest.revision)')
                ->whereColumn('latest.question_id', 'question_versions.question_id'))
            ->with('question:id,bank_id')
            ->orderBy('question_id')
            ->get()
            ->groupBy(fn (QuestionVersion $version): string => $version->question->bank_id);
    }
}
