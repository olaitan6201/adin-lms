<?php

namespace App\Services\Admin;

use App\Enums\Assessment\AssessmentWindow;
use App\Enums\EnrolmentStatus;
use App\Models\AssessmentScore;
use App\Models\Enrolment;
use App\Models\Examination;
use App\Models\ExaminationAttempt;
use Carbon\CarbonImmutable;

/**
 * Scheduled sitting rows for the admin CBT desk examinations table.
 */
final class CbtExamRows
{
    /** @return list<array<string, mixed>> */
    public function rows(): array
    {
        $exams = Examination::query()
            ->with([
                'item:id,title,maximum_score,gradebook_id',
                'item.gradebook.offering:id,external_offering_id,curriculum_course_id',
                'item.gradebook.offering.curriculumCourse.course:id,code',
            ])
            ->orderByDesc('opens_at')
            ->get();
        $offeringIds = $exams->map(fn (Examination $exam): string => $exam->item->gradebook->offering_id)->unique();
        $totals = Enrolment::query()
            ->whereIn('offering_id', $offeringIds)
            ->where('status', EnrolmentStatus::Registered->value)
            ->selectRaw('offering_id, count(*) as total')
            ->groupBy('offering_id')
            ->pluck('total', 'offering_id');
        $attempts = ExaminationAttempt::query()
            ->whereIn('exam_id', $exams->pluck('id'))
            ->selectRaw('exam_id, count(distinct enrolment_id) as total')
            ->groupBy('exam_id')
            ->pluck('total', 'exam_id');
        $released = AssessmentScore::query()
            ->whereIn('item_id', $exams->pluck('item_id'))
            ->whereNotNull('released_at')
            ->pluck('item_id')
            ->flip();
        $now = CarbonImmutable::now();

        return $exams->map(function (Examination $exam) use ($totals, $attempts, $released, $now): array {
            $offering = $exam->item->gradebook->offering;

            return [
                'id' => $exam->id,
                'title' => $exam->item->title,
                'course' => $offering->curriculumCourse?->course?->code ?? 'No course code',
                'date' => $exam->opens_at->timezone(config('app.timezone'))->format('d M Y, H:i'),
                'duration' => intdiv((int) $exam->duration_seconds, 60).' min',
                'candidates' => (int) ($totals[$offering->id] ?? 0),
                'attempts' => (int) ($attempts[$exam->id] ?? 0),
                'state' => AssessmentWindow::between($exam->opens_at, $exam->closes_at, $now)->value,
                'release' => $released->has($exam->item_id) ? 'Released' : 'Manual approval',
                'accommodations' => $exam->accommodations()->count(),
                'detail' => route('admin.cbt.examinations.show', ['examination' => $exam->id], absolute: false),
            ];
        })->all();
    }
}
