<?php

namespace App\Services\Admin;

use App\Models\Question;
use App\Models\QuestionBank;
use App\Models\QuestionVersion;
use App\Services\Assessment\PrivateFigures;
use App\Services\Assessment\QuestionDefinition;
use App\Services\Assessment\ScheduledBanks;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Question bank rows and the per-bank question list the admin CBT desk shows.
 */
final class CbtBankRows
{
    public function __construct(
        private QuestionDefinition $definition,
        private PrivateFigures $figures,
        private ScheduledBanks $scheduled,
    ) {}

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
        $sittings = $this->scheduled->sittings($banks->pluck('id')->all());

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
            'sittings' => $sittings[$bank->id] ?? 0,
            'detail' => route($detailRoute, ['bank' => $bank->id], absolute: false),
        ])->all();
    }

    /**
     * The banks a paper is picked out of: what each is called, how many questions it holds and which kinds
     * those are. Both scheduling desks answer their blueprint with this list, so a bank reads the same on
     * either door.
     *
     * @param  list<string>  $courseIds
     * @return list<array{id: string, title: string, items: int, types: string}>
     */
    public function picks(array $courseIds, string $detailRoute): array
    {
        return array_map(
            fn (array $row): array => [
                'id' => $row['id'],
                'title' => $row['topic'],
                'items' => $row['questions'],
                'types' => $row['types'],
            ],
            $this->rows($courseIds, $detailRoute),
        );
    }

    /**
     * The questions of one bank, each with the values a desk would save back to its update route. A bank
     * whose questions a scheduled paper carries is frozen, so its rows carry no revise address and no answer fields to revise.
     *
     * @return array<string, mixed>
     */
    public function detail(QuestionBank $bank, string $updateRoute): array
    {
        $bank->loadMissing('course:id,code');
        $sittings = $this->scheduled->sittings([$bank->id])[$bank->id] ?? 0;
        $versions = $this->latestVersions([$bank->id])->get($bank->id, collect());

        return [
            'id' => $bank->id,
            'topic' => $bank->topic,
            'course' => $bank->course?->code ?? 'No course code',
            'courseId' => $bank->course_id,
            'access' => $bank->access->value,
            'sittings' => $sittings,
            'questions' => $versions->map(fn (QuestionVersion $version): array => $this->question(
                $version,
                $bank,
                $updateRoute,
                $sittings,
            ))->all(),
        ];
    }

    /** @return array<string, mixed> */
    private function question(QuestionVersion $version, QuestionBank $bank, string $updateRoute, int $sittings): array
    {
        $frozen = $sittings > 0;

        return [
            'id' => $version->question_id,
            'revision' => $version->revision,
            'kind' => $version->kind->value,
            'prompt' => $this->figures->signed($version->prompt),
            'values' => $frozen ? null : $this->definition->form($version) + ['topic' => $bank->topic],
            'update' => $frozen ? null : route($updateRoute, ['question' => $version->question_id], absolute: false),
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
