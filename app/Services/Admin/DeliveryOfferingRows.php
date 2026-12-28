<?php

namespace App\Services\Admin;

use App\Enums\EnrolmentStatus;
use App\Enums\OfferingDeliveryMode;
use App\Enums\OfferingLifecycleAction;
use App\Enums\OfferingStatus;
use App\Models\ClassSession;
use App\Models\Enrolment;
use App\Models\Module;
use App\Models\Offering;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Delivery register reads: pipeline counts per lifecycle state and the offering rows the filter row
 * narrows, decorated from the same query so the table, the cards and the export agree.
 */
final class DeliveryOfferingRows
{
    private const ROWS_PER_PAGE = 25;

    public function __construct(
        private DeliveryTeachingTeams $teams,
        private DeliveryRegisterQuery $query,
    ) {}

    /**
     * Offerings per lifecycle state under the filters other than state itself, so a card never blanks
     * the other cards when it is the control choosing the state.
     *
     * @param  array<string, string>  $filters
     * @return list<array{state: string, offerings: int}>
     */
    public function pipeline(array $filters): array
    {
        $counts = $this->query->statusCounts($filters);

        return array_map(
            fn (OfferingStatus $state): array => [
                'state' => $state->value,
                'offerings' => (int) $counts->get($state->value, 0),
            ],
            OfferingStatus::cases(),
        );
    }

    /**
     * One page of the register, the number of offerings the filters match and the neighbouring page
     * numbers. The total is the filtered count so the badge above the table can only ever describe
     * rows the table can be scrolled or paged to, and the window says which of those rows the page
     * holds, because a paged table must not read like the whole register.
     *
     * @param  array<string, string>  $filters
     * @return array{rows: list<array<string, mixed>>, total: int, current: int, last: int, from: int|null, to: int|null, previous: int|null, next: int|null}
     */
    public function rows(array $filters, int $page = 1): array
    {
        $query = $this->query->offerings($filters);
        $total = (clone $query)->count();
        $offerings = $query->simplePaginate(self::ROWS_PER_PAGE, ['offerings.*'], 'offering_page', $page);
        $rows = $this->decorate($offerings->getCollection());

        return [
            'rows' => $rows,
            'total' => $total,
            'current' => $offerings->currentPage(),
            'last' => max(1, (int) ceil($total / self::ROWS_PER_PAGE)),
            'from' => $offerings->firstItem(),
            'to' => $offerings->lastItem(),
            'previous' => $offerings->onFirstPage() ? null : $offerings->currentPage() - 1,
            'next' => $offerings->hasMorePages() ? $offerings->currentPage() + 1 : null,
        ];
    }

    /**
     * Every offering the register lists under the filters, across all pages, decorated exactly as the
     * table shows them so a downloaded register and the screen on it cannot disagree.
     *
     * @param  array<string, string>  $filters
     * @param  Closure(list<array<string, mixed>>): void  $batch
     */
    public function batch(array $filters, Closure $batch): void
    {
        $this->query->offerings($filters)->chunk(self::ROWS_PER_PAGE, function (Collection $offerings) use ($batch): void {
            $batch($this->decorate($offerings));
        });
    }

    /**
     * @param  Collection<int, Offering>  $offerings
     * @return list<array<string, mixed>>
     */
    private function decorate(Collection $offerings): array
    {
        $ids = $offerings->pluck('id');
        $staff = $this->teams->byOffering($ids);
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
                'curriculum_course_id' => $offering->curriculum_course_id,
                'semester_id' => $offering->semester_id,
                'code' => $offering->curriculumCourse?->course?->code,
                'title' => $offering->curriculumCourse?->courseRevision?->title ?? $offering->curriculumCourse?->title,
                'term' => $this->term($offering),
                'section' => $offering->section,
                'mode' => OfferingDeliveryMode::tryFrom((string) $offering->delivery_mode)?->value,
                ...$this->teams->summary($staff->get($offering->id, collect())->all(), $offering->lead_lecturer_id),
                'students' => (int) $registered->get($offering->id, 0),
                'sessions' => (int) $sessions->get($offering->id, 0),
                'lessons' => (int) $modules->get($offering->id, 0),
                'copied' => $offering->copied_from !== null,
                'completion' => $this->completion($offering->id, $learners, $modules, $completed),
                'state' => $offering->status->value,
                'approvedBy' => $offering->approvedBy?->full_name,
                'approvedAt' => $offering->approved_at?->toDateString(),
                'allocated' => $staff->has($offering->id),
                ...$this->publication($offering),
                'allocation' => route('admin.delivery.allocations', ['offering' => $offering->id], absolute: false),
                'content' => route('admin.content', ['offering' => $offering->id], absolute: false),
                'classroom' => route('admin.classroom', ['offering' => $offering->id], absolute: false),
                'overview' => $this->overview($offering),
            ])
            ->all();
    }

    /**
     * The course overview desk for the catalogue course this offering was drawn from, which an
     * offering without a curriculum listing cannot open.
     */
    private function overview(Offering $offering): ?string
    {
        $course = $offering->curriculumCourse?->course_id;

        return $course === null
            ? null
            : route('admin.course', ['course' => $course], absolute: false);
    }

    /**
     * Where the desk posts a publication decision, listed only for the states the lifecycle admits it
     * from. A row cannot then offer a transition the server would refuse as unavailable.
     *
     * @return array{prepare: string|null, publish: string|null, unpublish: string|null, archive: string|null}
     */
    private function publication(Offering $offering): array
    {
        $admissible = fn (OfferingLifecycleAction $action): ?string => $action->allows($offering->status)
            ? route("admin.delivery.{$action->value}", ['offering' => $offering->id], absolute: false)
            : null;

        return [
            'prepare' => $admissible(OfferingLifecycleAction::Prepare),
            'publish' => $admissible(OfferingLifecycleAction::Publish),
            'unpublish' => $admissible(OfferingLifecycleAction::Unpublish),
            'archive' => $admissible(OfferingLifecycleAction::Archive),
        ];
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
