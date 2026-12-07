<?php

namespace App\Services\Student;

use App\Enums\Assessment\ItemKind;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * The three figures under the Continue learning card, each backed by a row this learner owns.
 *
 * @phpstan-type ScopeShape array{ids: list<string>, enrolmentIds: list<string>, thisWeek: int}
 */
final class StudentOverviewFigures
{
    public function __construct(private readonly StudentOverviewCourses $courses) {}

    /**
     * @param  ScopeShape  $courses
     * @return list<array{label: string, value: string, hint: string}>
     */
    public function build(User $user, array $courses): array
    {
        $week = (int) $courses['thisWeek'];
        $quiz = $this->nextQuiz($user, $courses);
        $waiting = $this->awaitingFeedback($courses);

        return [
            [
                'label' => 'Lessons completed this week',
                'value' => (string) $week,
                'hint' => $week === 0 ? 'Nothing logged in the last 7 days' : 'Logged in the last 7 days',
            ],
            ['label' => 'Next quiz', 'value' => $quiz['value'], 'hint' => $quiz['hint']],
            ['label' => 'Feedback waiting', 'value' => (string) $waiting['count'], 'hint' => $waiting['hint']],
        ];
    }

    /**
     * The soonest quiz linked to a lesson this learner may open, in the order they will meet it.
     *
     * @param  ScopeShape  $courses
     * @return array{value: string, hint: string}
     */
    private function nextQuiz(User $user, array $courses): array
    {
        $quiz = $this->courses->lessons($user, $courses['ids'])
            ->join('module_quizzes as mq', 'mq.module_id', '=', 'm.id')
            ->join('assessment_items as i', 'i.id', '=', 'mq.assessment_item_id')
            ->where('i.kind', ItemKind::Exam)
            ->orderBy('m.position')
            ->orderBy('m.id')
            ->first(['m.title', 'i.id as item_id', 'i.title as quiz']);

        if ($quiz === null) {
            return ['value' => 'None', 'hint' => 'No quiz is linked to your lessons yet'];
        }

        $opens = DB::table('examinations as ex')->where('ex.item_id', $quiz->item_id)->min('ex.opens_at');

        return [
            'value' => $opens === null ? 'In '.$quiz->title : $this->day(Carbon::parse($opens)->timezone(config('app.timezone'))),
            'hint' => (string) $quiz->quiz.' · '.Str::limit((string) $quiz->title, 40),
        ];
    }

    private function day(Carbon $moment): string
    {
        return $moment->gt(now()->addWeek()) ? $moment->format('j M') : $moment->format('l');
    }

    /**
     * Submitted work with no mark against it: the name of the job, never a score.
     *
     * @param  ScopeShape  $courses
     * @return array{count: int, hint: string}
     */
    private function awaitingFeedback(array $courses): array
    {
        if ($courses['enrolmentIds'] === []) {
            return ['count' => 0, 'hint' => 'Nothing you have handed in'];
        }

        $titles = DB::table('submissions as sub')
            ->join('submission_versions as v', 'v.submission_id', '=', 'sub.id')
            ->join('assignments as a', 'a.id', '=', 'sub.assignment_id')
            ->join('assessment_items as i', 'i.id', '=', 'a.item_id')
            ->whereIn('sub.enrolment_id', $courses['enrolmentIds'])
            ->whereNotExists(fn ($query) => $query->from('submission_versions as newer')
                ->whereColumn('newer.submission_id', '=', 'sub.id')
                ->whereColumn('newer.revision', '>', 'v.revision'))
            ->whereNotExists(fn ($query) => $query->from('assessment_scores as sc')
                ->whereColumn('sc.submission_version_id', '=', 'v.id'))
            ->pluck('i.title')
            ->unique()
            ->values();

        if ($titles->isEmpty()) {
            return ['count' => 0, 'hint' => 'Nothing you have handed in'];
        }

        return ['count' => $titles->count(), 'hint' => Str::limit($titles->implode(', '), 70)];
    }
}
