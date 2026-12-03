<?php

namespace App\Services\Lecturer;

use App\Enums\EnrolmentStatus;
use App\Enums\OfferingDeliveryMode;
use App\Enums\OfferingStatus;
use App\Models\Enrolment;
use App\Models\LessonProgress;
use App\Models\Offering;

/**
 * Offering facts and the first page of the registered roster for one offering.
 */
final class WorkspaceRoster
{
    /** @return list<array{label: string, value: string}> */
    public function details(Offering $offering, int $learners): array
    {
        return [
            ['label' => 'Delivery mode', 'value' => $this->mode($offering->delivery_mode) ?? 'Not recorded'],
            ['label' => 'Offering status', 'value' => $this->status($offering->status)],
            ['label' => 'Term', 'value' => $offering->semester?->session?->label ?? 'Not scheduled'],
            ['label' => 'Section', 'value' => (string) ($offering->section ?? 'Not set')],
            ['label' => 'Enrolled students', 'value' => (string) $learners],
        ];
    }

    /** @return array{total: int, rows: list<array<string, mixed>>} */
    public function students(Offering $offering, int $modules): array
    {
        $roster = Enrolment::query()
            ->where('offering_id', $offering->id)
            ->where('status', EnrolmentStatus::Registered->value)
            ->with(['student.user:id,full_name'])
            ->get(['id', 'student_id']);

        $completed = LessonProgress::query()
            ->join('modules', 'modules.id', '=', 'lesson_progress.module_id')
            ->where('modules.offering_id', $offering->id)
            ->whereNotNull('lesson_progress.completed_at')
            ->groupBy('lesson_progress.enrolment_id')
            ->selectRaw('lesson_progress.enrolment_id, count(*) as total')
            ->pluck('total', 'enrolment_id');

        $rows = $roster
            ->sortBy(fn (Enrolment $enrolment): string => (string) $enrolment->student?->user?->full_name)
            ->take(5)
            ->map(fn (Enrolment $enrolment): array => [
                'id' => $enrolment->id,
                'name' => $enrolment->student?->user?->full_name ?? 'Unassigned learner',
                'completion' => $modules === 0
                    ? null
                    : (int) round(100 * (int) ($completed[$enrolment->id] ?? 0) / $modules),
            ])
            ->values()
            ->all();

        return ['total' => $roster->count(), 'rows' => $rows];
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

    private function status(OfferingStatus $status): string
    {
        return match ($status) {
            OfferingStatus::Draft => 'Draft',
            OfferingStatus::Published => 'Published',
            OfferingStatus::Unpublished => 'Unpublished',
            OfferingStatus::Archived => 'Archived',
        };
    }
}
