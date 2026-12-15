<?php

namespace App\Services\Booking;

use App\Models\BookingSlot;
use App\Models\Lecturer;
use App\Models\Offering;
use App\Models\User;
use App\Services\Lookups\LikeSearch;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * The two server-backed pickers the booking desks use. A person never types a staff number or a course
 * code from memory: each list is filtered to what the caller may actually reference, and the writer
 * revalidates the chosen id. Short queries answer with nothing so the field cannot enumerate a register.
 */
final class BookingLookup
{
    private const MINIMUM = 2;

    private const LIMIT = 20;

    public function __construct(private readonly BookingAccess $access) {}

    /**
     * Lecturers this learner is entitled to reach who are still offering a time.
     *
     * @return list<array{value: string, label: string, description: string|null}>
     */
    public function lecturers(User $actor, string $term): array
    {
        $needle = trim($term);
        $student = $this->access->studentFor($actor);

        if (mb_strlen($needle) < self::MINIMUM || $student === null) {
            return [];
        }

        $reachable = $this->access->reachableLecturerIds($student->id);
        $offerings = $this->access->enrolledOfferingIds($student->id);

        if ($reachable === []) {
            return [];
        }

        return Lecturer::query()
            ->join('users', 'users.id', '=', 'lecturers.user_id')
            ->whereIn('lecturers.id', $reachable)
            ->whereIn('lecturers.id', $this->offeringLecturers($reachable, $offerings))
            ->where(fn (Builder $query) => $this->search($query, $needle))
            ->orderBy('users.full_name')
            ->limit(self::LIMIT)
            ->get(['lecturers.id', 'lecturers.staff_number', 'users.full_name'])
            ->map(fn (Lecturer $lecturer): array => [
                'value' => $lecturer->id,
                'label' => $lecturer->full_name,
                'description' => $lecturer->staff_number,
            ])
            ->all();
    }

    /**
     * Courses the publishing lecturer teaches, as the scoped reference the slot writer accepts.
     *
     * @return list<array{value: string, label: string, description: string|null}>
     */
    public function courses(User $actor, string $term): array
    {
        $needle = trim($term);
        $lecturerId = $this->access->lecturerId($actor);

        if (mb_strlen($needle) < self::MINIMUM || $lecturerId === null) {
            return [];
        }

        $taught = $this->taughtOfferings($lecturerId);

        if ($taught === []) {
            return [];
        }

        return Offering::query()
            ->leftJoin('curriculum_courses', 'curriculum_courses.id', '=', 'offerings.curriculum_course_id')
            ->leftJoin('courses', 'courses.id', '=', 'curriculum_courses.course_id')
            ->whereIn('offerings.id', $taught)
            ->where(fn (Builder $query) => $this->searchCourses($query, $needle))
            ->orderBy('courses.code')
            ->limit(self::LIMIT)
            ->get(['offerings.id', 'offerings.external_offering_id', 'courses.code', 'curriculum_courses.title'])
            ->map(fn (Offering $offering): array => [
                'value' => $offering->id,
                'label' => trim(($offering->code ?? $offering->external_offering_id ?? '').' '.(string) $offering->title),
                'description' => $offering->code,
            ])
            ->all();
    }

    /** @return Builder<Lecturer> */
    private function search(Builder $query, string $needle): Builder
    {
        LikeSearch::contains($query, 'users.full_name', $needle);
        LikeSearch::contains($query, 'lecturers.staff_number', $needle, or: true);

        return $query;
    }

    private function searchCourses(Builder $query, string $needle): void
    {
        LikeSearch::contains($query, 'courses.code', $needle);
        LikeSearch::contains($query, 'curriculum_courses.title', $needle, or: true);
        LikeSearch::contains($query, 'offerings.external_offering_id', $needle, or: true);
    }

    /**
     * The lecturer ids that still have a bookable time for this learner, as a subquery so the picker
     * cannot offer a name whose board would come back empty.
     *
     * @param  list<string>  $reachable
     * @param  list<string>  $offerings
     * @return Builder<BookingSlot>
     */
    private function offeringLecturers(array $reachable, array $offerings): Builder
    {
        return BookingSlot::query()
            ->select('lecturer_id')
            ->offered($reachable, $offerings);
    }

    /**
     * @return list<string>
     */
    private function taughtOfferings(string $lecturerId): array
    {
        $allocated = DB::table('teaching_allocations')->where('lecturer_id', $lecturerId)->pluck('offering_id');
        $leads = DB::table('offerings')->where('lead_lecturer_id', $lecturerId)->pluck('id');

        return $allocated->merge($leads)->unique()->values()->all();
    }
}
