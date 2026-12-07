<?php

namespace App\Services\Admin;

use App\Enums\Assessment\AssessmentWindow;
use App\Enums\EnrolmentStatus;
use App\Models\AssessmentScore;
use App\Models\Enrolment;
use App\Models\Examination;
use App\Models\ExaminationAttempt;
use App\Models\ExamSlot;
use App\Services\Assessment\DeskPoints;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * A sitting's blueprint, attempt papers and access settings for the desk drawer.
 *
 * The blueprint is the bank list the sitting was scheduled against, so a section is a bank and a slot is
 * a draw from it; the question a candidate actually met is read from that candidate's attempt, never here.
 */
final class CbtExaminationView
{
    /**
     * A sitting's blueprint, attempt papers and access settings for the desk drawer. Every reader of this
     * view owns the paper, so the slots carry their question text.
     *
     * @return array<string, mixed>
     */
    public function read(Examination $exam): array
    {
        $exam->load(['item:id,title,maximum_score,gradebook_id', 'item.gradebook.offering.curriculumCourse.course:id,code']);
        $offering = $exam->item->gradebook->offering;
        $now = CarbonImmutable::now();
        $policy = $exam->security_policy ?? [];
        $slots = $exam->slots()->with('drawFromBank:id,topic')->orderBy('position')->get();
        $types = $this->types($slots);

        return [
            'id' => $exam->id,
            'title' => $exam->item->title,
            'course' => $offering->curriculumCourse?->course?->code ?? 'No course code',
            'maximum' => DeskPoints::show((string) $exam->item->maximum_score),
            'opensAt' => $exam->opens_at->timezone(config('app.timezone'))->format('d M Y, H:i'),
            'closesAt' => $exam->closes_at->timezone(config('app.timezone'))->format('d M Y, H:i'),
            'duration' => intdiv((int) $exam->duration_seconds, 60).' min',
            'maxAttempts' => (int) $exam->max_attempts,
            'shuffle' => $exam->shuffle_options,
            'shuffleQuestions' => $exam->shuffle_questions,
            'timed' => (int) $exam->duration_seconds > 0,
            'draws' => $slots->count(),
            'state' => AssessmentWindow::between($exam->opens_at, $exam->closes_at, $now)->value,
            'release' => AssessmentScore::where('item_id', $exam->item_id)->whereNotNull('released_at')->exists()
                ? 'Released'
                : 'Manual approval',
            'policy' => [
                'Observe visibility' => (bool) ($policy['observe_visibility'] ?? false),
                'Block copy' => (bool) ($policy['prevent_copy'] ?? false),
            ],
            'candidates' => Enrolment::where('offering_id', $offering->id)->where('status', EnrolmentStatus::Registered->value)->count(),
            'accommodations' => $exam->accommodations()->count(),
            'sections' => $this->sections($slots, $types),
            'slots' => $slots->map(fn (ExamSlot $slot): array => $this->slot($slot))->all(),
            'attempts' => $exam->attempts()
                ->with([
                    'enrolment.student:id,user_id,matric_number,source_name',
                    'enrolment.student.user:id,full_name',
                ])
                ->orderBy('started_at')
                ->get()
                ->map(fn (ExaminationAttempt $attempt): array => $this->attempt($attempt))
                ->all(),
        ];
    }

    /**
     * The blueprint grouped the way a paper section reads: the bank a section draws from, how many items
     * it carries, the marks it is worth and the kinds that bank holds.
     *
     * @param  Collection<int, ExamSlot>  $slots
     * @param  array<string, string>  $types
     * @return list<array<string, mixed>>
     */
    private function sections(Collection $slots, array $types): array
    {
        return $slots->groupBy(fn (ExamSlot $slot): string => (string) $slot->draw_from_bank_id)
            ->map(function (Collection $group, string $bank) use ($types): array {
                $marks = $group->map(fn (ExamSlot $slot): string => (string) $slot->points)->all();

                return [
                    'section' => $group->first()?->drawFromBank?->topic ?? 'A removed bank',
                    'items' => $group->count(),
                    'marks' => DeskPoints::total($marks),
                    'types' => $types[$bank] ?? 'No questions yet',
                ];
            })
            ->values()
            ->all();
    }

    /**
     * What each scheduled bank can yield. The paper draws one question per slot, so a section reports the
     * bank's repertoire rather than a question no author ever named.
     *
     * @param  Collection<int, ExamSlot>  $slots
     * @return array<string, string>
     */
    private function types(Collection $slots): array
    {
        $banks = $slots->pluck('draw_from_bank_id')->filter()->unique()->values()->all();
        if ($banks === []) {
            return [];
        }

        $rows = DB::table('questions')
            ->join('question_versions', 'question_versions.question_id', '=', 'questions.id')
            ->whereIn('questions.bank_id', $banks)
            ->orderBy('question_versions.kind')
            ->get(['questions.bank_id as bank', 'question_versions.kind as kind']);

        return $rows->groupBy('bank')
            ->map(fn (Collection $group): string => $group->pluck('kind')->unique()->implode(', '))
            ->all();
    }

    /** @return array<string, mixed> */
    private function slot(ExamSlot $slot): array
    {
        return [
            'id' => $slot->id,
            'kind' => 'Bank draw',
            'question' => 'Draw from '.($slot->drawFromBank?->topic ?? 'a removed bank'),
            'points' => DeskPoints::show((string) $slot->points),
        ];
    }

    /** @return array<string, mixed> */
    private function attempt(ExaminationAttempt $attempt): array
    {
        $student = $attempt->enrolment?->student;

        return [
            'id' => $attempt->id,
            'student' => $student?->user?->full_name ?? $student?->source_name ?? 'Student',
            'matric' => $student?->matric_number ?? 'No matric number',
            'ordinal' => (int) $attempt->ordinal,
            'started' => $attempt->started_at->timezone(config('app.timezone'))->format('d M, H:i'),
            'state' => $attempt->state->value,
        ];
    }
}
