<?php

namespace App\Services\Admin;

use App\Enums\EnrolmentStatus;
use App\Enums\OfferingDeliveryMode;
use App\Enums\OfferingStatus;
use App\Models\ClassSession;
use App\Models\Enrolment;
use App\Models\Module;
use App\Models\Offering;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Delivery register reads: pipeline counts per lifecycle state and one row per offering.
 */
final class DeliveryOfferingRows
{
    private const LIMIT = 100;

    /** @return list<array{state: string, offerings: int}> */
    public function pipeline(): array
    {
        $counts = Offering::query()
            ->select('status', DB::raw('count(*) as total'))
            ->groupBy('status')
            ->pluck('total', 'status');

        return array_map(
            fn (OfferingStatus $state): array => [
                'state' => $state->value,
                'offerings' => (int) $counts->get($state->value, 0),
            ],
            OfferingStatus::cases(),
        );
    }

    /** @return list<array<string, mixed>> */
    public function rows(): array
    {
        $offerings = $this->offerings();
        $ids = $offerings->pluck('id');
        $instructors = $this->instructors($ids);
        $learners = $this->counter(Enrolment::query()->whereIn('offering_id', $ids));
        $registered = $this->counter(
            Enrolment::query()->where('status', EnrolmentStatus::Registered)->whereIn('offering_id', $ids),
        );
        $sessions = $this->counter(ClassSession::query()->whereIn('offering_id', $ids));
        $modules = $this->counter(Module::query()->whereIn('offering_id', $ids));
        $completed = $this->completed($ids);

        return $offerings
            ->map(fn (Offering $offering): array => [
                'id' => $offering->id,
                'external' => $offering->external_offering_id,
                'code' => $offering->curriculumCourse?->course?->code,
                'title' => $offering->curriculumCourse?->title,
                'term' => $this->term($offering),
                'section' => $offering->section,
                'mode' => OfferingDeliveryMode::tryFrom((string) $offering->delivery_mode)?->value,
                'instructors' => $instructors->get($offering->id, collect())->values()->all(),
                'students' => (int) $registered->get($offering->id, 0),
                'sessions' => (int) $sessions->get($offering->id, 0),
                'completion' => $this->completion($offering->id, $learners, $modules, $completed),
                'state' => $offering->status->value,
                'approvedBy' => $offering->approvedBy?->full_name,
                'approvedAt' => $offering->approved_at?->toDateString(),
                'allocated' => $instructors->has($offering->id),
                'unpublish' => route('admin.delivery.unpublish', ['offering' => $offering->id], absolute: false),
            ])
            ->all();
    }

    /** @return Collection<int, Offering> */
    private function offerings(): Collection
    {
        return Offering::query()
            ->with([
                'curriculumCourse:id,title,course_id',
                'curriculumCourse.course:id,code',
                'semester:id,position,session_id',
                'semester.session:id,label',
                'approvedBy:id,full_name',
            ])
            ->orderBy('external_offering_id')
            ->orderBy('id')
            ->limit(self::LIMIT)
            ->get();
    }

    /**
     * Lecturer names per offering, straight from the allocation rows.
     *
     * @param  Collection<int, string>  $ids
     * @return Collection<string, Collection<int, string>>
     */
    private function instructors(Collection $ids): Collection
    {
        return DB::table('teaching_allocations')
            ->join('lecturers', 'lecturers.id', '=', 'teaching_allocations.lecturer_id')
            ->join('users', 'users.id', '=', 'lecturers.user_id')
            ->whereIn('teaching_allocations.offering_id', $ids)
            ->orderBy('users.full_name')
            ->get(['teaching_allocations.offering_id', 'users.full_name'])
            ->groupBy('offering_id')
            ->map(fn (Collection $group): Collection => $group->pluck('full_name'));
    }

    /** @param Builder<Enrolment|ClassSession|Module> $query */
    private function counter(Builder $query): Collection
    {
        return $query
            ->select('offering_id', DB::raw('count(*) as total'))
            ->groupBy('offering_id')
            ->pluck('total', 'offering_id');
    }

    /**
     * Completed lessons per offering from lesson_progress over that offering's enrolments.
     *
     * @param  Collection<int, string>  $ids
     */
    private function completed(Collection $ids): Collection
    {
        return DB::table('lesson_progress')
            ->select('enrolments.offering_id', DB::raw('count(*) as total'))
            ->join('enrolments', 'enrolments.id', '=', 'lesson_progress.enrolment_id')
            ->whereIn('enrolments.offering_id', $ids)
            ->whereNotNull('lesson_progress.completed_at')
            ->groupBy('enrolments.offering_id')
            ->pluck('total', 'enrolments.offering_id');
    }

    private function completion(
        string $offeringId,
        Collection $learners,
        Collection $modules,
        Collection $completed,
    ): ?int {
        $expected = (int) $learners->get($offeringId, 0) * (int) $modules->get($offeringId, 0);

        if ($expected === 0) {
            return null;
        }

        return (int) round(100 * (int) $completed->get($offeringId, 0) / $expected);
    }

    private function term(Offering $offering): ?string
    {
        $semester = $offering->semester;

        if ($semester === null) {
            return null;
        }

        return trim(implode(' · ', array_filter([
            $semester->session?->label,
            'Semester '.$semester->position,
        ])), ' ·') ?: null;
    }
}
