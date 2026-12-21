<?php

namespace App\Services\Lecturer;

use App\Enums\EnrolmentStatus;
use App\Enums\OfferingDeliveryMode;
use App\Enums\OfferingStatus;
use App\Models\Enrolment;
use App\Models\LessonProgress;
use App\Models\Offering;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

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
        $total = $this->registered($offering)->count();
        $roster = $this->named($offering)->limit(5)->get(['enrolments.id', 'users.full_name']);
        $completed = $this->completed($offering, $roster->pluck('id')->all());

        $rows = $roster
            ->map(fn (Enrolment $enrolment): array => [
                'id' => $enrolment->id,
                'name' => $enrolment->full_name ?? 'Unassigned learner',
                'completion' => $modules === 0
                    ? null
                    : (int) round(100 * (int) ($completed[$enrolment->id] ?? 0) / $modules),
            ])
            ->values()
            ->all();

        return ['total' => $total, 'rows' => $rows];
    }

    /**
     * The whole roster in the order the register reads it. The name lives one join away, so the database orders
     * the rows and the desk reads each learner once rather than hydrating a student and a user per enrolment
     * only to sort them in PHP.
     *
     * @return array{total: int, rows: list<array<string, mixed>>}
     */
    public function roster(Offering $offering, int $modules): array
    {
        $registered = $this->named($offering)->get(['enrolments.id', 'users.full_name', 'students.matric_number']);
        $completed = $this->completed($offering);
        $rows = $registered
            ->map(fn (Enrolment $enrolment): array => [
                'id' => $enrolment->id,
                'name' => $enrolment->full_name ?? 'Unassigned learner',
                'matric' => $enrolment->matric_number ?? '—',
                'completion' => $modules === 0
                    ? null
                    : (int) round(100 * (int) ($completed[$enrolment->id] ?? 0) / $modules),
            ])
            ->values()
            ->all();

        return ['total' => count($rows), 'rows' => $rows];
    }

    /** @return Builder<Enrolment> */
    private function registered(Offering $offering): Builder
    {
        return Enrolment::query()
            ->where('enrolments.offering_id', $offering->id)
            ->where('enrolments.status', EnrolmentStatus::Registered->value);
    }

    /**
     * The registered roster joined to the name it is read in, with the enrolment identifier breaking ties so two
     * loads of the same roster put their learners in the same order.
     *
     * @return Builder<Enrolment>
     */
    private function named(Offering $offering): Builder
    {
        return $this->registered($offering)
            ->leftJoin('students', 'students.id', '=', 'enrolments.student_id')
            ->leftJoin('users', 'users.id', '=', 'students.user_id')
            ->orderByRaw("coalesce(users.full_name, '')")
            ->orderBy('enrolments.id');
    }

    /** @return Collection<string, int> */
    private function completed(Offering $offering, ?array $enrolments = null): Collection
    {
        return LessonProgress::query()
            ->join('modules', 'modules.id', '=', 'lesson_progress.module_id')
            ->where('modules.offering_id', $offering->id)
            ->when($enrolments !== null, fn (Builder $query): Builder => $query->whereIn('lesson_progress.enrolment_id', $enrolments))
            ->whereNotNull('lesson_progress.completed_at')
            ->groupBy('lesson_progress.enrolment_id')
            ->selectRaw('lesson_progress.enrolment_id, count(*) as total')
            ->pluck('total', 'enrolment_id');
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
