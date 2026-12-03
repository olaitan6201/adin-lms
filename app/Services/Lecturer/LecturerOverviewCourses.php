<?php

namespace App\Services\Lecturer;

use App\Enums\OfferingDeliveryMode;
use App\Enums\OfferingStatus;
use App\Models\Offering;
use App\Models\User;
use App\Services\Insights\InsightScope;
use App\Services\Insights\ReportAudience;
use Illuminate\Support\Collection;

final class LecturerOverviewCourses
{
    public function __construct(
        private readonly InsightScope $scope,
        private readonly WorkloadTotalsService $totals,
    ) {}

    /**
     * @return array{
     *     ids: list<string>,
     *     codes: array<string, string>,
     *     enrolled: array<string, int>,
     *     rows: list<array<string, mixed>>,
     *     semester: ?string
     * }
     */
    public function build(User $user): array
    {
        $offerings = $this->offerings($this->scope->offerings($user, ReportAudience::Lecturer)->pluck('o.id')->all());
        $offerings = $this->currentSemester($offerings);

        $summaries = $this->totals->forOfferings($offerings->pluck('id'));
        $rows = [];
        $codes = [];
        $enrolled = [];

        foreach ($offerings as $offering) {
            $summary = $summaries->get($offering->id);
            $code = $offering->curriculumCourse?->course?->code ?? $offering->external_offering_id ?? $offering->id;
            $registered = (int) ($summary['enrolled'] ?? 0);
            $completed = (int) ($summary['completed'] ?? 0);
            $codes[$offering->id] = $code;
            $enrolled[$offering->id] = $registered;
            $rows[] = [
                'id' => $offering->id,
                'code' => $code,
                'title' => $offering->curriculumCourse?->title ?? 'Course title pending',
                'term' => $offering->semester === null
                    ? null
                    : $offering->semester->session?->label.' · Semester '.$offering->semester->position,
                'mode' => $this->mode($offering->delivery_mode),
                'enrolled' => $registered,
                'completion' => $registered === 0 ? null : (int) round(100 * $completed / $registered),
                'openHref' => route('lecturer.courses.show', $offering->id, false),
                'state' => $offering->status->value,
                'stateLabel' => $this->stateLabel($offering->status),
            ];
        }

        return [
            'ids' => array_keys($codes),
            'codes' => $codes,
            'enrolled' => $enrolled,
            'rows' => $rows,
            'semester' => $this->semesterLabel($offerings),
        ];
    }

    /** @param list<string> $ids @return Collection<int, Offering> */
    private function offerings(array $ids): Collection
    {
        if ($ids === []) {
            return collect();
        }

        return Offering::query()
            ->whereIn('offerings.id', $ids)
            ->with(['curriculumCourse.course', 'semester.session'])
            ->get()
            ->sortBy(fn (Offering $offering): string => implode('|', [
                $offering->curriculumCourse?->course?->code ?? '',
                (string) $offering->section,
                $offering->id,
            ]))
            ->values();
    }

    /**
     * The term containing today, so the page describes the semester actually running;
     * when no allocated term covers today, every allocation is kept.
     *
     * @param  Collection<int, Offering>  $offerings
     * @return Collection<int, Offering>
     */
    private function currentSemester(Collection $offerings): Collection
    {
        $today = now()->toDateString();
        $current = $offerings->first(fn (Offering $offering): bool => $offering->semester !== null
            && $offering->semester->starts_on->toDateString() <= $today
            && $offering->semester->ends_on->toDateString() >= $today);

        return $current === null
            ? $offerings
            : $offerings->where('semester_id', $current->semester_id)->values();
    }

    /** @param Collection<int, Offering> $offerings */
    private function semesterLabel(Collection $offerings): ?string
    {
        if ($offerings->pluck('semester_id')->unique()->count() !== 1) {
            return null;
        }

        $offering = $offerings->first();
        $semester = $offering?->semester;
        if ($semester?->session === null) {
            return null;
        }

        return $semester->session->label.': semester '.$semester->position;
    }

    private function stateLabel(OfferingStatus $status): string
    {
        return match ($status) {
            OfferingStatus::Draft => 'Draft',
            OfferingStatus::Published => 'Published',
            OfferingStatus::Unpublished => 'Unpublished',
            OfferingStatus::Archived => 'Archived',
        };
    }

    private function mode(?string $value): ?string
    {
        return match ($value) {
            OfferingDeliveryMode::Online->value => 'Online',
            OfferingDeliveryMode::Blended->value => 'Blended',
            OfferingDeliveryMode::FaceToFace->value => 'Face to face',
            default => null,
        };
    }
}
