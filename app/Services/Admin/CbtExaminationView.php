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

/**
 * A sitting's blueprint, attempt papers and access settings for the desk drawer.
 *
 * The blueprint is the paper itself: each slot names the question the lecturer chose and the mark it carries.
 * A section is the bank those chosen questions were taken from. Which revision a candidate actually met is
 * read from that candidate's attempt, never here.
 */
final class CbtExaminationView
{
    /** How much of a question prompt a blueprint row shows. */
    private const EXCERPT = 90;

    /**
     * @return array<string, mixed>
     */
    public function read(Examination $exam): array
    {
        $exam->load(['item:id,title,maximum_score,gradebook_id', 'item.gradebook.offering.curriculumCourse.course:id,code']);
        $offering = $exam->item->gradebook->offering;
        $now = CarbonImmutable::now();
        $policy = $exam->security_policy ?? [];
        $slots = $this->slots($exam);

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
            'questions' => $slots->count(),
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
            'sections' => $this->sections($slots),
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
     * The paper in the order it is served, each slot carrying the question it names and that question's bank.
     *
     * @return Collection<int, ExamSlot>
     */
    private function slots(Examination $exam): Collection
    {
        return $exam->slots()
            ->with([
                'question:id,bank_id',
                'question.bank:id,topic',
                'question.latestVersion:id,question_id,kind,prompt',
            ])
            ->orderBy('position')
            ->get();
    }

    /**
     * The paper grouped by the shelf its questions came from: the bank, how many questions it contributes,
     * the marks they add up to and the kinds they are.
     *
     * @param  Collection<int, ExamSlot>  $slots
     * @return list<array<string, mixed>>
     */
    private function sections(Collection $slots): array
    {
        return $slots->groupBy(fn (ExamSlot $slot): string => (string) $slot->question?->bank_id)
            ->map(function (Collection $group): array {
                $marks = $group->map(fn (ExamSlot $slot): string => (string) $slot->points)->all();

                return [
                    'section' => $group->first()?->question?->bank?->topic ?? 'A question that is no longer filed',
                    'items' => $group->count(),
                    'marks' => DeskPoints::total($marks),
                    'types' => $this->kinds($group),
                ];
            })
            ->values()
            ->all();
    }

    /**
     * @param  Collection<int, ExamSlot>  $slots
     */
    private function kinds(Collection $slots): string
    {
        $kinds = $slots->map(fn (ExamSlot $slot): ?string => $slot->question?->latestVersion?->kind?->value)
            ->filter()
            ->unique()
            ->implode(', ');

        return $kinds === '' ? 'No question yet' : $kinds;
    }

    /** @return array<string, mixed> */
    private function slot(ExamSlot $slot): array
    {
        $question = $slot->question?->latestVersion;

        return [
            'id' => $slot->id,
            'kind' => $question?->kind?->value ?? 'Question',
            'question' => $this->plain($question?->prompt) ?: 'A question that is no longer filed',
            'points' => DeskPoints::show((string) $slot->points),
        ];
    }

    /** The prompt as one line of readable text, short enough for a blueprint row. */
    private function plain(?string $prompt): string
    {
        $text = trim((string) preg_replace('/\s+/u', ' ', strip_tags((string) $prompt)));

        return mb_strlen($text) > self::EXCERPT ? mb_substr($text, 0, self::EXCERPT).'…' : $text;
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
