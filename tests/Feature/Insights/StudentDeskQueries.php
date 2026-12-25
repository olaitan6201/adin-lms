<?php

namespace Tests\Feature\Insights;

use App\Enums\Learning\AttendanceStatus;
use Illuminate\Support\Str;

/**
 * The learner's landing page, rebuilt from the rows the campus holds rather than from the services that serve
 * it: the register, its lesson counts, the owed assignments, the attendance roll-up, and the four cards and the
 * lead sentence they add up to.
 */
trait StudentDeskQueries
{
    use CampusHandles;
    use StudentDeskAttendance;
    use StudentDeskPending;
    use StudentDeskPhrases;
    use StudentDeskReads;

    /**
     * @return array{description: string, subtitle: string, tiles: list<array<string, mixed>>, rows: list<array<string, mixed>>,
     *               pending: list<array<string, mixed>>, pendingCount: int, pendingNote: string, attendance: array<string, mixed>,
     *               units: string, ids: list<string>, codes: array<string, string>, seats: list<string>,
     *               sessions: array{present: int, total: int}}
     */
    private function scannedStudentDesk(string $login): array
    {
        $register = $this->studentCourses($login);
        $lessons = $this->openLessons($this->demoUser($login), $register['ids']);
        $seats = array_values($register['enrolments']);
        $tally = $this->lessonTally($seats, $lessons, $register['ids']);
        $pending = $this->pendingAssignments($register['ids'], $seats, $register['codes']);
        $attendance = $this->attendanceCard($login, $register['ids']);
        $rows = $this->scannedStudentRows($register, $tally);
        $span = $this->deskSpan();

        return [
            'description' => $this->studentDescription(count($rows), $pending['count'], $pending['note'], $span),
            'subtitle' => count($rows).' registered '.Str::plural('course', count($rows)).$span,
            'tiles' => $this->studentTiles($rows, $register['units'], $tally['week'], $pending, $attendance),
            'rows' => $rows,
            'pending' => $pending['rows'],
            'pendingCount' => $pending['count'],
            'pendingNote' => $pending['note'],
            'attendance' => $attendance,
            'units' => $register['units'],
            'seats' => $seats,
            'ids' => $register['ids'],
            'codes' => $register['codes'],
            'sessions' => $this->scannedSessions($login, $register['ids']),
        ];
    }

    /**
     * @param  array{ids: list<string>, codes: array<string, string>, titles: array<string, string>}  $register
     * @param  array{totals: array<string, int>, done: array<string, int>}  $tally
     * @return list<array<string, mixed>>
     */
    private function scannedStudentRows(array $register, array $tally): array
    {
        $rows = [];

        foreach ($register['ids'] as $offering) {
            $total = (int) ($tally['totals'][$offering] ?? 0);
            $done = (int) ($tally['done'][$offering] ?? 0);
            $rows[] = [
                'id' => (string) $offering,
                'code' => $register['codes'][$offering],
                'title' => $register['titles'][$offering],
                'progress' => $total === 0 ? 0 : min(100, (int) round(100 * $done / $total)),
                'lessonsCompleted' => $done,
                'lessonsTotal' => $total,
            ];
        }

        return $rows;
    }

    /**
     * The four cards in the order the page renders them.
     *
     * @param  array{week: int}  $tally
     * @return list<array<string, mixed>>
     */
    private function studentTiles(array $rows, string $units, int $lessonsThisWeek, array $pending, array $attendance): array
    {
        $completed = array_sum(array_column($rows, 'lessonsCompleted'));

        return [
            $this->tile('courses', 'Registered courses', (string) count($rows), null, null,
                $units.' '.Str::plural('unit', (int) round((float) $units))),
            $this->tile('lessons', 'Lessons completed', (string) $completed,
                $lessonsThisWeek > 0 ? '+'.$lessonsThisWeek : null, $lessonsThisWeek > 0 ? 'up' : null,
                $lessonsThisWeek > 0 ? 'this week' : 'none this week'),
            $this->tile('pending', 'Assignments pending', (string) $pending['count'], null, null, $pending['note']),
            $this->tile('attendance', 'Attendance', $attendance['rate'], $attendance['change'],
                $attendance['changeTone'], $attendance['changeLabel']),
        ];
    }

    /** @return array<string, mixed> */
    private function tile(string $id, string $label, ?string $value, ?string $change, ?string $tone, string $note): array
    {
        return ['id' => $id, 'label' => $label, 'value' => $value, 'change' => $change, 'changeTone' => $tone, 'changeLabel' => $note];
    }

    /** The lead sentence, which is the register count and the pending count read aloud. */
    private function studentDescription(int $courses, int $pending, string $note, string $span): string
    {
        if ($courses === 0) {
            return 'No registered course is published to you yet.';
        }

        $running = $courses.' registered '.Str::plural('course', $courses)
            .($courses === 1 ? ' is' : ' are').' running'.$span.'.';

        if ($pending === 0) {
            return $running.' No assignment is waiting for you.';
        }

        return $running.' '.$pending.' '.Str::plural('assignment', $pending).' outstanding, '.$note.'.';
    }

    /**
     * The sessions the roll-up is built from: every mark of a class that happened, in the term running today.
     *
     * @param  list<string>  $ids
     * @return array{present: int, total: int}
     */
    private function scannedSessions(string $login, array $ids): array
    {
        $today = today()->toDateString();
        $marks = $this->attendanceMarks($this->demoUser($login), $ids)
            ->filter(fn (object $row): bool => $this->termRuns($row, $today));

        return ['present' => $marks->where('status', AttendanceStatus::Present->value)->count(),
            'total' => $marks->count()];
    }
}
