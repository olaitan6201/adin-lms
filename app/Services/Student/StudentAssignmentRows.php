<?php

namespace App\Services\Student;

use App\Enums\Assessment\AssessmentWindow;
use App\Services\Assessment\DeskFiles;
use App\Services\Assessment\DeskPoints;
use App\Services\Insights\ReportRelease;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * The learner's own assignment rows: window word, newest upload, stored receipt, released mark.
 *
 * Uploads are reached through submission_recipients.enrolment_id and marks through the same gate
 * SubmissionVisibility::scores(false, ...) applies on the assignment page. The desk's cohort counts
 * are never read here, and no file row is selected by its storage path.
 *
 * The panels under the register name the upload and the released sentence themselves, so this build
 * hands that material back rather than being queried a second time for the same fact.
 *
 * @phpstan-type Upload array{version: object|null, files: list<array{name: string, size: string, bytes: int}>, bytes: int}
 * @phpstan-type Found array{rows: list<array<string, mixed>>, open: object|null, outstanding: int,
 *     uploads: array<string, Upload>, returned: array<string, object|null>}
 */
final class StudentAssignmentRows
{
    /** The two window-open words that still owe this learner an upload. */
    private const OPEN_STATES = ['Not submitted', 'Not started'];

    private const COLUMNS = ['a.id', 'a.opens_at', 'a.due_at', 'a.closes_at', 'a.editable', 'a.group_work',
        'a.late_policy', 'a.accepted_formats', 'a.max_bytes', 'b.offering_id', 'i.id as item_id', 'i.title',
        'i.maximum_score'];

    /** Both panel maps are keyed by assignment id, in the register's own order. @return Found */
    public function build(array $scope): array
    {
        $found = $this->assignments($scope);
        $versions = $this->uploads($scope, $found);
        $files = $this->files($versions);
        $scores = $this->released($scope, $found);
        $rows = [];
        $uploads = [];
        $returned = [];
        $open = null;
        $outstanding = 0;

        foreach ($found as $assignment) {
            $version = $versions[$assignment->id] ?? null;
            $score = $scores[$assignment->item_id] ?? null;
            $held = $version === null ? [] : ($files[$version->id] ?? []);
            $rows[] = $row = $this->row($assignment, $scope['codes'][$assignment->offering_id] ?? 'Course', $version, $score);
            $uploads[$assignment->id] = ['version' => $version, 'files' => $held, 'bytes' => array_sum(array_column($held, 'bytes'))];
            $returned[$assignment->id] = $score;

            if (in_array($row['state'], self::OPEN_STATES, true)) {
                $outstanding++;
                $open ??= $assignment;
            }
        }

        return ['rows' => $rows, 'open' => $open, 'outstanding' => $outstanding, 'uploads' => $uploads, 'returned' => $returned];
    }

    /** Every assignment set on the offerings this learner is registered for, soonest due first. */
    private function assignments(array $scope): Collection
    {
        return DB::table('assignments as a')
            ->join('assessment_items as i', 'i.id', '=', 'a.item_id')
            ->join('gradebooks as b', 'b.id', '=', 'i.gradebook_id')
            ->whereIn('b.offering_id', $scope['ids'])
            ->orderBy('a.due_at')
            ->orderBy('a.id')
            ->get(self::COLUMNS);
    }

    /** This learner's own upload per assignment, ranked in the database so the winner never depends on result order. */
    private function uploads(array $scope, Collection $found): array
    {
        $versions = DB::table('submission_versions as v')
            ->join('submissions as sub', 'sub.id', '=', 'v.submission_id')
            ->join('submission_recipients as r', 'r.version_id', '=', 'v.id')
            ->whereIn('r.enrolment_id', $scope['enrolmentIds'])
            ->whereIn('sub.assignment_id', $found->pluck('id')->all())
            ->select('v.id', 'v.receipt', 'v.submitted_at', 'sub.assignment_id')
            ->selectRaw('row_number() over (partition by sub.assignment_id order by v.submitted_at desc, v.revision desc, v.id desc) as newest');

        return $this->firstRanked($versions, 'hand', 'assignment_id');
    }

    /** The newest released mark per item — the only source of a score or a feedback sentence. */
    private function released(array $scope, Collection $found): array
    {
        $scores = ReportRelease::score(DB::table('assessment_scores as sc'))
            ->whereIn('sc.enrolment_id', $scope['enrolmentIds'])
            ->whereIn('sc.item_id', $found->pluck('item_id')->all())
            ->select('sc.item_id', 'sc.points', 'sc.feedback')
            ->selectRaw('row_number() over (partition by sc.item_id order by sc.revision desc, sc.id desc) as newest');

        return $this->firstRanked($scores, 'mark', 'item_id');
    }

    /**
     * Rank one of each partition, read back from the database. Every superseded revision used to travel to PHP so
     * the newest could be picked out of the result order, which shipped rows the register discards and let an
     * unspecified tie decide which mark a learner sees.
     *
     * @param  Builder  $ranked  a select carrying a `newest` row_number column
     * @return array<string, object>
     */
    private function firstRanked(Builder $ranked, string $alias, string $key): array
    {
        $rows = DB::query()->fromSub($ranked, $alias)->where("{$alias}.newest", 1)->get();
        $kept = [];

        foreach ($rows as $record) {
            $kept[(string) $record->{$key}] = $record;
        }

        return $kept;
    }

    /** @return array<string, list<array{name: string, size: string, bytes: int}>> Never the object key. */
    private function files(array $versions): array
    {
        $grouped = [];
        $found = DB::table('submission_files as sf')
            ->join('files as f', 'f.id', '=', 'sf.file_id')
            ->whereIn('sf.version_id', array_column($versions, 'id'))
            ->orderBy('f.filename')
            ->get(['sf.version_id', 'f.filename', 'f.size_bytes']);

        foreach ($found as $file) {
            $grouped[(string) $file->version_id][] = [
                'name' => (string) $file->filename,
                'size' => DeskFiles::size((int) $file->size_bytes),
                'bytes' => (int) $file->size_bytes,
            ];
        }

        return $grouped;
    }

    /** The nine keys of StudentAssignmentRow in resources/js/types/student/assignments.ts. @return array<string, mixed> */
    private function row(object $assignment, string $code, ?object $version, ?object $score): array
    {
        $now = Carbon::now(config('app.timezone'))->toImmutable();
        $opens = $this->moment($assignment->opens_at);
        $due = $this->moment($assignment->due_at);
        $sent = $version === null ? null : $this->moment($version->submitted_at);
        $window = AssessmentWindow::between($opens, $this->moment($assignment->closes_at), $now);
        $state = match (true) {
            $window === AssessmentWindow::Scheduled => 'Opens '.$opens->format('j M'),
            $score !== null => 'Returned',
            $version === null && $window === AssessmentWindow::Closed => 'Closed',
            $version === null => $due->lte($now->addDays(3)) ? 'Not submitted' : 'Not started',
            $sent->gt($due) => 'Late',
            $window === AssessmentWindow::Closed => 'Awaiting feedback',
            default => 'Submitted',
        };
        $marks = $score === null
            ? null
            : DeskPoints::show((string) $score->points).' / '.DeskPoints::show((string) $assignment->maximum_score);
        $action = match (true) {
            $window === AssessmentWindow::Scheduled => null,
            $version !== null => 'View submission',
            $window === AssessmentWindow::Open => 'Submit',
            default => 'View',
        };

        return [
            'id' => (string) $assignment->id,
            'title' => (string) $assignment->title,
            'code' => $code,
            'due' => $due->format('j M, H:i'),
            'state' => $state,
            'tone' => $this->tone($state),
            'score' => $marks,
            'href' => $window === AssessmentWindow::Scheduled ? null : route('assignments.show', $assignment->id, false),
            'actionLabel' => $action,
        ];
    }

    /** The badge tone behind a state word, inside the tones the shared Badge renders. */
    private function tone(string $state): string
    {
        return match ($state) {
            'Returned' => 'emerald',
            'Submitted', 'Awaiting feedback' => 'sky',
            'Late', 'Closed' => 'rose',
            'Not submitted' => 'amber',
            default => 'slate',
        };
    }

    /** An instant read the way the learner tiles read one: app timezone, no timezone suffix. */
    private function moment(mixed $at): CarbonImmutable
    {
        return Carbon::parse((string) $at)->timezone(config('app.timezone'))->toImmutable();
    }
}
