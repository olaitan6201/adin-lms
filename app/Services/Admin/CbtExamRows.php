<?php

namespace App\Services\Admin;

use App\Enums\Assessment\AssessmentWindow;
use App\Enums\EnrolmentStatus;
use App\Models\AssessmentScore;
use App\Models\Enrolment;
use App\Models\Examination;
use App\Models\ExaminationAttempt;
use App\Models\ExamSlot;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;

/**
 * Scheduled sitting rows for the admin CBT desk examinations table.
 */
final class CbtExamRows
{
    /**
     * Sittings an actor may see. A null offering list is the unbounded desk; an empty list is nobody.
     *
     * @param  list<string>|null  $scopeIds  Offerings whose sittings the actor may list; null is every sitting.
     * @return list<array<string, mixed>>
     */
    public function rows(?array $scopeIds = null, string $detailRoute = 'admin.cbt.examinations.show'): array
    {
        $exams = Examination::query()
            ->with([
                'item:id,title,maximum_score,gradebook_id',
                'item.gradebook.offering:id,external_offering_id,curriculum_course_id',
                'item.gradebook.offering.curriculumCourse.course:id,code',
            ])
            ->when(
                $scopeIds !== null,
                fn (Builder $query) => $query->whereHas(
                    'item.gradebook',
                    fn (Builder $gradebook) => $gradebook->whereIn('offering_id', $scopeIds),
                ),
            )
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
        $questions = ExamSlot::query()
            ->whereIn('exam_id', $exams->pluck('id'))
            ->selectRaw('exam_id, count(*) as total')
            ->groupBy('exam_id')
            ->pluck('total', 'exam_id');
        $released = AssessmentScore::query()
            ->whereIn('item_id', $exams->pluck('item_id'))
            ->whereNotNull('released_at')
            ->pluck('item_id')
            ->flip();
        $now = CarbonImmutable::now();

        return $exams->map(function (Examination $exam) use ($totals, $attempts, $questions, $released, $detailRoute, $now): array {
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
                'questions' => (int) ($questions[$exam->id] ?? 0),
                'shuffle' => $exam->shuffle_options,
                // Any armed hall control, not just the two switches the desk started with: the pill warns the
                // officer that candidates are held to constrained conditions and their breaches are counted.
                'guard' => $this->guards($exam),
                'conditions' => route('assessment.integrity', ['exam' => $exam->id], absolute: false),
                'detail' => route($detailRoute, ['examination' => $exam->id], absolute: false),
            ];
        })->all();
    }

    /** Whether this sitting runs under any examination-hall control a candidate is held to. */
    private function guards(Examination $exam): bool
    {
        $policy = $exam->lockdown();
        $switches = array_diff_key($policy, ['max_violations' => null]);

        return in_array(true, $switches, true);
    }
}
