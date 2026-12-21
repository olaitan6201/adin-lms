<?php

namespace App\Services\Student;

use App\Enums\OfferingDeliveryMode;
use App\Models\CourseOutcome;
use App\Models\Enrolment;
use App\Models\Offering;
use App\Models\User;
use App\Services\Community\CommunityAudience;
use App\Services\Integrations\LibraryProfiles;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;

/**
 * The chrome around the learner's course player. The lesson rows stay the desk's, so the player and the
 * authoring desk release the same content; a figure with no column behind it is left out, not guessed.
 */
final class StudentCoursePlayer
{
    public function __construct(
        private readonly StudentOverviewCourses $courses,
        private readonly StudentOverviewAttendance $attendance,
        private readonly StudentCoursePlayerReading $reading,
        private readonly CommunityAudience $audience,
        private readonly LibraryProfiles $integrations,
    ) {}

    /**
     * @param  Collection<int, array<string, mixed>>  $lessons  the released lessons the desk built for this learner
     * @return array<string, mixed> the props, in the order resources/js/types/student/course-player.ts declares them
     */
    public function build(Request $request, User $user, Offering $offering, ?Enrolment $enrolment, Collection $lessons): array
    {
        $course = collect($this->courses->build($user)['rows'])->first(fn (array $row): bool => $row['id'] === $offering->id);
        abort_if($course === null, 404);
        $current = $this->current($request, $offering, $lessons);
        $board = Route::has('community.board') && $this->audience->learners($offering->id)->whereKey($user->id)->exists();

        return [
            'header' => [
                'code' => $course['code'],
                'mode' => OfferingDeliveryMode::tryFrom((string) $offering->delivery_mode)?->label(),
                'lecturer' => $this->lecturer($offering),
                'progress' => (int) $course['progress'],
            ],
            'meters' => $this->meters($user, $offering, $enrolment, $course),
            'questionHref' => $board ? route('community.board', $offering, false) : null,
            'integrationHref' => $this->integrations->href($user, $offering),
            'resources' => $this->reading->resources($current),
            'activities' => $this->reading->activities($current, $offering, $enrolment),
            'outcomes' => $this->outcomes($offering),
            'currentId' => $current === null ? null : (string) $current['id'],
            'previous' => $this->neighbour($lessons, $current, -1),
            'next' => $this->neighbour($lessons, $current, 1),
            'updatedLabel' => $this->updatedLabel($current),
            'offlineHref' => Route::has('student.downloads') ? route('student.downloads', [], false) : null,
        ];
    }

    /** The lead lecturer's name; no lead, or a blank profile, reads as nothing rather than an empty label. */
    private function lecturer(Offering $offering): ?string
    {
        $name = trim((string) DB::table('lecturers as l')->join('users as u', 'u.id', '=', 'l.user_id')
            ->where('l.id', $offering->lead_lecturer_id)->value('u.full_name'));

        return $name === '' ? null : $name;
    }

    /**
     * What the course sets out to teach, in the order the curriculum register lists it. A course with no
     * recorded outcome reads as an empty list, which the player leaves off the page rather than labelling.
     *
     * @return list<string>
     */
    private function outcomes(Offering $offering): array
    {
        return CourseOutcome::where('curriculum_course_id', $offering->curriculum_course_id)
            ->orderBy('created_at')->orderBy('id')->pluck('statement')->all();
    }

    /**
     * A progress line appears only when this course can measure it, so the page never draws a bar it invented.
     * The register's own row is passed in, which keeps the percentage identical to the dashboard's.
     *
     * @return list<array<string, mixed>>
     */
    private function meters(User $user, Offering $offering, ?Enrolment $enrolment, array $course): array
    {
        $register = $this->attendance->build($user, [$offering->id]);
        $lessons = (int) $course['lessonsTotal'];
        $set = DB::table('assignments as a')->join('assessment_items as i', 'i.id', '=', 'a.item_id')
            ->join('gradebooks as b', 'b.id', '=', 'i.gradebook_id')->where('b.offering_id', $offering->id)->pluck('a.id');
        $handed = $enrolment === null ? 0 : DB::table('submissions')->where('enrolment_id', $enrolment->id)
            ->whereIn('assignment_id', $set)->distinct()->count('assignment_id');
        $meters = [];

        if ($lessons > 0) {
            $meters[] = ['label' => 'Content completed', 'value' => (int) $course['progress'],
                'caption' => $course['lessonsCompleted'].' of '.$lessons.' '.Str::plural('lesson', $lessons)];
        }

        if ($set->isNotEmpty()) {
            $meters[] = ['label' => 'Assignments submitted', 'value' => (int) round(100 * $handed / $set->count()),
                'caption' => $handed.' of '.$set->count().' '.Str::plural('assignment', $set->count())];
        }

        if ($register['rate'] !== null) {
            $meters[] = ['label' => 'Attendance', 'value' => (int) $register['rate'], 'caption' => $register['changeLabel']];
        }

        return $meters;
    }

    /**
     * The lesson being read: a released lesson of this course, else the first released one.
     *
     * @param  Collection<int, array<string, mixed>>  $lessons
     * @return array<string, mixed>|null
     */
    private function current(Request $request, Offering $offering, Collection $lessons): ?array
    {
        $wanted = $request->query('lesson');

        if (is_string($wanted) && $wanted !== '') {
            $owner = DB::table('modules')->where('id', $wanted)->value('offering_id');
            abort_if($owner !== null && $owner !== $offering->id, 404);
        }
        $chosen = is_string($wanted) ? $lessons->first(fn (array $lesson): bool => $lesson['id'] === $wanted) : null;

        return $chosen ?? $lessons->first();
    }

    /** The released lesson one step either side of this one; the ends of the course have none. */
    private function neighbour(Collection $lessons, ?array $current, int $offset): ?array
    {
        $index = $current === null ? false : $lessons->search(fn (array $lesson): bool => $lesson['id'] === $current['id']);
        $row = $index === false ? null : $lessons[$index + $offset] ?? null;

        return $row === null ? null : ['id' => (string) $row['id'], 'position' => (int) $row['position'],
            'title' => (string) $row['title']];
    }

    /** The desk does not hand out modules.updated_at, so the lesson being read is asked for it once. */
    private function updatedLabel(?array $lesson): ?string
    {
        $changed = $lesson === null ? null : DB::table('modules')->where('id', $lesson['id'])->value('updated_at');

        return $changed === null ? null : Carbon::parse($changed)->timezone(config('app.timezone'))->format('j M Y');
    }
}
