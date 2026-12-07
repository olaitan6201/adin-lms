<?php

namespace App\Services\Student;

use App\Models\Accommodation;
use App\Models\AttemptQuestion;
use App\Models\ExaminationAttempt;
use App\Services\Assessment\DeskPoints;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * The facts a candidate may be told about the paper in front of them: which attempt this is, how many the
 * server allows, the window this sitting was governed by and the marks the questions on it carry.
 *
 * Every value is read, never decided. The cap and the window are the same accommodation override
 * StartAttempt enforced when the paper opened, and the marks come from this attempt's own attempt_questions
 * rows rather than the blueprint, so editing a bank afterwards cannot move a paper somebody is already sitting.
 * Nothing here touches a score, an answer key, a rubric, another candidate's work or a visibility record.
 */
final class ExamPaperChrome
{
    /**
     * The additive half of the attempt block; the resource's own id, expires_at and state keys are untouched.
     *
     * @param  Collection<int, AttemptQuestion>  $questions
     * @return array{ordinal: int, max_attempts: int, total_marks: string, opens_at: string, closes_at: string}
     */
    public function attempt(ExaminationAttempt $attempt, Collection $questions): array
    {
        $exam = $attempt->exam;
        $rules = $this->overrides($attempt);
        $points = $questions->pluck('possible_points')->map(fn (mixed $point): string => (string) $point)->all();

        return [
            'ordinal' => (int) $attempt->ordinal,
            'max_attempts' => (int) ($rules['max_attempts'] ?? $exam->max_attempts),
            'total_marks' => DeskPoints::total($points),
            'opens_at' => $this->moment($rules['opens_at'] ?? $exam->opens_at),
            'closes_at' => $this->moment($rules['closes_at'] ?? $exam->closes_at),
        ];
    }

    /**
     * The marks each question on the paper carries, added beside the keys the candidate resource already sends.
     *
     * @param  Collection<int, AttemptQuestion>  $questions
     * @param  list<array<string, mixed>>  $paper
     * @return list<array<string, mixed>>
     */
    public function questions(Collection $questions, array $paper): array
    {
        $marks = $questions->pluck('possible_points', 'id')->all();

        return array_values(array_map(fn (array $row): array => $row + [
            'marks' => DeskPoints::show((string) ($marks[$row['id']] ?? '0')),
        ], $paper));
    }

    /** The override this attempt was opened under, which is the record the sitting has to be read against. */
    private function overrides(ExaminationAttempt $attempt): array
    {
        return Accommodation::where('exam_id', $attempt->exam_id)
            ->where('enrolment_id', $attempt->enrolment_id)
            ->first()?->overrides ?? [];
    }

    /** An instant in the same words the learner surfaces use: app timezone, machine-readable, no timezone name. */
    private function moment(mixed $at): string
    {
        return Carbon::parse((string) $at)->timezone(config('app.timezone'))->toIso8601String();
    }
}
