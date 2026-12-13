<?php

namespace App\Services\Student;

use App\Models\User;
use App\Services\Assessment\DeskFiles;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Number;
use Illuminate\Support\Str;

/**
 * The learner's assignment register: every assignment on their published, registered courses,
 * each one read back as this learner's own state. Scope and course codes come from the same
 * StudentOverviewCourses build the course register uses, so the two screens cannot disagree.
 */
final class StudentAssignments
{
    public function __construct(
        private readonly StudentOverviewCourses $courses,
        private readonly StudentAssignmentRows $rows,
        private readonly StudentAssignmentPanels $panels,
    ) {}

    /** @return array<string, mixed> The props, in the order resources/js/types/student/assignments.ts declares. */
    public function build(User $user): array
    {
        $scope = $this->courses->build($user);
        $found = $this->rows->build($scope);
        $rows = $found['rows'];
        $outstanding = $found['outstanding'];

        return [
            'description' => $this->description($rows, $outstanding),
            'rows' => $rows,
            'outstanding' => $outstanding,
            'outstandingLabel' => $outstanding.' outstanding',
            'rules' => $found['open'] === null ? null : $this->rules($found['open'], $scope['codes']),
            'submissions' => $this->panels->submissions($rows, $found['uploads']),
            'feedback' => $this->panels->feedback($rows, $found['returned']),
            'note' => $this->note($rows, $outstanding),
            'calendarHref' => $this->calendarHref($user),
        ];
    }

    /**
     * The outline link only ships when this learner can actually open it: an unlinked calendar is a
     * dead control, and the route is authorised off the student record the way the rail authorises it.
     */
    private function calendarHref(User $user): ?string
    {
        return Route::has('insights.calendar') && $user->student()->exists()
            ? route('insights.calendar', [], false)
            : null;
    }

    /**
     * The soonest-due open row's own rules. The register lists every assignment, so the card has to name
     * the one it speaks for — course code included, because two courses can set the same title.
     *
     * @param  array<string, string>  $codes
     * @return array{subtitle: string, formats: string, maxSize: string, late: string, revision: string,
     *     individualOrGroup: string}
     */
    private function rules(object $record, array $codes): array
    {
        $formats = json_decode((string) $record->accepted_formats, true) ?: [];
        $policy = json_decode((string) $record->late_policy, true) ?: [];
        $allow = (bool) ($policy['allow'] ?? false);
        $penalty = max(0, min(100, (int) ($policy['penalty_percent'] ?? 0)));

        return [
            'subtitle' => 'Applied to '.(string) $record->title.' on '.($codes[$record->offering_id] ?? 'Course'),
            'formats' => $formats === []
                ? 'None recorded'
                : Str::upper(implode(', ', array_map(strval(...), $formats))),
            'maxSize' => DeskFiles::size((int) $record->max_bytes),
            'late' => $allow ? ($penalty === 0 ? 'Accepted, no penalty' : "Accepted, {$penalty}% penalty") : 'Not accepted',
            'revision' => $this->accepted($record->editable)
                ? 'Until '.$this->closing($record->closes_at)
                : 'Not allowed after the first upload',
            'individualOrGroup' => $this->accepted($record->group_work) ? 'Group' : 'Individual',
        ];
    }

    /** What the rows do and do not say, without promising a replacement the assignment may refuse. */
    private function note(array $rows, int $outstanding): string
    {
        if ($rows === []) {
            return 'Assignments appear here as soon as a lecturer sets one on a course you are registered for.';
        }

        $standing = $outstanding === 0
            ? 'Every assignment here is submitted or its window has closed.'
            : $outstanding.' '.Str::plural('assignment', $outstanding).' still open for you to submit.';
        $released = array_any($rows, fn (array $row): bool => $row['score'] !== null);

        return $standing.' '.($released
            ? 'A released mark is shown beside the assignment it belongs to.'
            : 'A mark and any written feedback appear here once the lecturer releases them.');
    }

    /** @param list<array<string, mixed>> $rows */
    private function description(array $rows, int $outstanding): string
    {
        if ($rows === []) {
            return 'No assignment has been set on the courses you are registered for yet.';
        }

        $count = count($rows);
        $courses = count(array_unique(array_column($rows, 'code')));
        $lead = Str::ucfirst((string) Number::spell($count)).' '.Str::plural('assignment', $count)
            .' across '.Number::spell($courses).' registered '.Str::plural('course', $courses);
        $waiting = $outstanding === 0 ? 'nothing outstanding' : Number::spell($outstanding).' outstanding';

        return $lead.', '.$waiting.'.';
    }

    /** The closing instant in the learner's own app-timezone words, with no timezone suffix. */
    private function closing(mixed $closesAt): string
    {
        return Carbon::parse((string) $closesAt)
            ->timezone(config('app.timezone'))
            ->format('j M, H:i');
    }

    /** A boolean column read through the query builder is driver-shaped, not PHP-shaped. */
    private function accepted(mixed $value): bool
    {
        return filter_var($value, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE) ?? false;
    }
}
