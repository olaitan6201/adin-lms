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
 */
final class CbtExaminationView
{
    /**
     * A sitting's blueprint, attempt papers and access settings for the desk drawer. Question text is
     * handed to readers who may edit the bank; everyone else sees the slot's shape without its stem.
     *
     * @return array<string, mixed>
     */
    public function read(Examination $exam, bool $stems = true): array
    {
        $exam->load(['item:id,title,maximum_score,gradebook_id', 'item.gradebook.offering.curriculumCourse.course:id,code']);
        $offering = $exam->item->gradebook->offering;
        $now = CarbonImmutable::now();
        $policy = $exam->security_policy ?? [];
        $slots = $exam->slots()->with([
            'fixedVersion.question.bank:id,topic',
            'drawFromBank:id,topic',
        ])->orderBy('position')->get();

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
            'timed' => (int) $exam->duration_seconds > 0,
            'draws' => $slots->whereNotNull('draw_from_bank_id')->count(),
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
            'slots' => $slots->map(fn (ExamSlot $slot): array => $this->slot($slot, $stems))->all(),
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
     * it carries, the marks it is worth and the question kinds it holds.
     *
     * @param  Collection<int, ExamSlot>  $slots
     * @return list<array<string, mixed>>
     */
    private function sections(Collection $slots): array
    {
        return $slots->groupBy(fn (ExamSlot $slot): string => $this->section($slot))
            ->map(fn (Collection $group, string $section): array => [
                'section' => $section,
                'items' => $group->count(),
                'marks' => DeskPoints::total($group->pluck('points')->map(fn ($point): string => (string) $point)->all()),
                'types' => $group->map(fn (ExamSlot $slot): string => $this->kind($slot))->unique()->implode(', '),
            ])
            ->values()
            ->all();
    }

    private function section(ExamSlot $slot): string
    {
        return $slot->fixed_version_id
            ? $slot->fixedVersion?->question?->bank?->topic ?? 'A removed bank'
            : $slot->drawFromBank?->topic ?? 'A removed bank';
    }

    private function kind(ExamSlot $slot): string
    {
        return $slot->fixed_version_id
            ? $slot->fixedVersion?->kind?->value ?? 'fixed'
            : 'random draw';
    }

    /** @return array<string, mixed> */
    private function slot(ExamSlot $slot, bool $stems): array
    {
        return [
            'id' => $slot->id,
            'kind' => $slot->fixed_version_id ? 'Fixed question' : 'Random draw',
            'question' => $slot->fixed_version_id
                ? $this->stem($slot, $stems)
                : 'Draw from '.($slot->drawFromBank?->topic ?? 'a removed bank'),
            'points' => DeskPoints::show((string) $slot->points),
        ];
    }

    private function stem(ExamSlot $slot, bool $stems): string
    {
        if (! $stems) {
            return 'Fixed question · revision '.$slot->fixedVersion?->revision;
        }

        return (string) $slot->fixedVersion?->prompt;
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
