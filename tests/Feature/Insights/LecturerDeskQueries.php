<?php

namespace Tests\Feature\Insights;

use App\Enums\OfferingStatus;
use App\Enums\PermissionCode;
use App\Enums\RoleCode;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * The lecturer desk recounted from the campus tables: which offerings the account holds, how many seats sit in
 * them, what is filed without a mark, which class ended with nothing recorded and which results were released.
 *
 * Nothing here names a class under test — the four tiles, the lead sentence and the course list are rebuilt
 * from the rows the way a person with a spreadsheet would read them, so the landing has to agree with the data
 * rather than with a copy of the service that produced it.
 */
trait LecturerDeskQueries
{
    use CampusHandles;
    use LecturerDeskReads;

    /**
     * The whole desk as the rows hold it: the lead sentence, the term header, the offerings in scope with their
     * cards beside them, and the filings the marking queue is made of.
     *
     * @return array{description: string, semester: ?string, ids: list<string>, courses: list<array<string, mixed>>, markingIds: list<string>, tiles: list<array<string, mixed>>}
     */
    private function scannedDesk(string $account): array
    {
        $courses = $this->deskCourses($account);
        $queue = $this->deskQueue($courses['ids']);
        $classes = $this->deskClassTally($courses['ids']);
        $released = $this->deskReleased($courses['ids']);

        return [
            'description' => $this->deskSentence(count($courses['rows']), $queue['awaiting']),
            'semester' => $courses['semester'],
            'ids' => $courses['ids'],
            'courses' => $courses['rows'],
            'markingIds' => $queue['ids'],
            'tiles' => $this->deskTiles($courses, $queue, $classes, $released),
        ];
    }

    /**
     * The offerings this account both holds a lecturer grant over and is allocated to, inside the term that
     * covers today, in the order the desk lists them.
     *
     * @return array{ids: list<string>, enrolled: array<string, int>, rows: list<array<string, mixed>>, semester: ?string}
     */
    private function deskCourses(string $account): array
    {
        $ids = $this->deskScopeIds($account);

        if ($ids === []) {
            return ['ids' => [], 'enrolled' => [], 'rows' => [], 'semester' => null];
        }

        $found = DB::table('offerings as o')
            ->join('curriculum_courses as cc', 'cc.id', '=', 'o.curriculum_course_id')
            ->join('courses as c', 'c.id', '=', 'cc.course_id')
            ->join('semesters as t', 't.id', '=', 'o.semester_id')
            ->join('academic_sessions as s', 's.id', '=', 't.session_id')
            ->whereIn('o.id', $ids)->orderBy('c.code')->orderBy('o.section')->orderBy('o.id')
            ->get(['o.id', 'o.status', 'o.delivery_mode', 'c.code', 'cc.title', 't.id as term', 't.position',
                't.starts_on', 't.ends_on', 's.label as session']);
        $running = $this->termCoveringToday($found);
        $kept = $running === null ? $found : $found->where('term', $running->term);
        $seats = $this->deskSeatTotals($kept->pluck('id')->all());
        $rows = $enrolled = [];

        foreach ($kept as $offering) {
            $registered = (int) ($seats[$offering->id]->registered ?? 0);
            $finished = (int) ($seats[$offering->id]->finished ?? 0);
            $enrolled[$offering->id] = $registered;
            $rows[] = [
                'id' => (string) $offering->id,
                'code' => (string) $offering->code,
                'title' => (string) $offering->title,
                'term' => $offering->session.' · Semester '.$offering->position,
                'mode' => $this->deskMode((string) $offering->delivery_mode),
                'enrolled' => $registered,
                'completion' => $registered === 0 ? null : (int) round(100 * $finished / $registered),
                'state' => (string) $offering->status,
                'stateLabel' => $this->deskState(OfferingStatus::from((string) $offering->status)),
            ];
        }

        return [
            'ids' => $kept->pluck('id')->all(),
            'enrolled' => $enrolled,
            'rows' => $rows,
            'semester' => $this->deskSemester($kept),
        ];
    }

    /** @return list<string> the classes this account may read, granted and allocated both */
    private function deskScopeIds(string $account): array
    {
        $user = $this->demoUser($account);

        return array_values(array_intersect(
            DB::table('role_grants as g')
                ->join('roles as r', 'r.id', '=', 'g.role_id')
                ->join('role_permissions as rp', 'rp.role_id', '=', 'r.id')
                ->join('permissions as p', 'p.id', '=', 'rp.permission_id')
                ->join('access_scopes as a', 'a.id', '=', 'g.scope_id')
                ->where('g.user_id', $user)->where('r.code', RoleCode::Lecturer->value)
                ->where('p.code', PermissionCode::RosterRead->value)
                ->pluck('a.offering_id')->all(),
            DB::table('teaching_allocations as ta')->join('lecturers as l', 'l.id', '=', 'ta.lecturer_id')
                ->where('l.user_id', $user)->pluck('ta.offering_id')->all(),
        ));
    }

    /**
     * The four cards, each labeled and figured from the reads it is supposed to hold.
     *
     * @param  array{rows: list<array<string, mixed>>, enrolled: array<string, int>}  $courses
     * @param  array{awaiting: int, new: int}  $queue
     * @param  array{live: int, recordings: int}  $classes
     * @param  Collection<int, object{published_at: string, value: float}>  $released
     * @return list<array<string, mixed>>
     */
    private function deskTiles(array $courses, array $queue, array $classes, Collection $released): array
    {
        $count = count($courses['rows']);
        $students = array_sum($courses['enrolled']);
        $mean = $released->isEmpty() ? null : number_format($released->avg('value'), 2);

        return [
            [
                'id' => 'courses', 'label' => 'Allocated courses', 'value' => (string) $count,
                'figure' => (string) $students, 'figureLabel' => Str::plural('student', $students).' total',
                'change' => null, 'changeTone' => null, 'changeLabel' => null, 'spark' => null,
            ],
            [
                'id' => 'marking', 'label' => 'Awaiting marking', 'value' => (string) $queue['awaiting'],
                'figure' => null, 'figureLabel' => null,
                'change' => $queue['new'].' arrived in the last 24 hours',
                'changeTone' => null, 'changeLabel' => null, 'spark' => null,
            ],
            [
                'id' => 'classes', 'label' => 'Live classes this week', 'value' => (string) $classes['live'],
                'figure' => (string) $classes['recordings'],
                'figureLabel' => Str::plural('recording', $classes['recordings']).' to publish',
                'change' => null, 'changeTone' => null, 'changeLabel' => null, 'spark' => null,
            ],
            [
                'id' => 'score', 'label' => $count === 1 ? "Mean score, {$courses['rows'][0]['code']}" : 'Mean score',
                'value' => $mean, 'figure' => null, 'figureLabel' => null, 'change' => null, 'changeTone' => null,
                'changeLabel' => null, 'spark' => $this->deskSpark($released),
            ],
        ];
    }

    /** @param Collection<int, object> $found @return ?object the term whose dates hold today */
    private function termCoveringToday(Collection $found): ?object
    {
        $today = today()->toDateString();

        return $found->first(fn (object $row): bool => $row->starts_on <= $today && $row->ends_on >= $today);
    }

    /** @param Collection<int, object> $kept @return ?string the term header the desk prints */
    private function deskSemester(Collection $kept): ?string
    {
        if ($kept->count() === 0 || $kept->pluck('term')->unique()->count() !== 1) {
            return null;
        }

        return $kept->first()->session.': semester '.$kept->first()->position;
    }

    private function deskSentence(int $courses, int $awaiting): string
    {
        if ($courses === 0) {
            return 'No teaching allocations are recorded for you this semester.';
        }

        $queue = $awaiting === 0
            ? 'No submissions are waiting for a mark.'
            : $awaiting.' '.Str::plural('submission', $awaiting).($awaiting === 1 ? ' is' : ' are').' waiting for a mark.';

        return $courses.' '.Str::plural('course', $courses).($courses === 1 ? ' is' : ' are')
            .' running this semester. '.$queue;
    }
}
