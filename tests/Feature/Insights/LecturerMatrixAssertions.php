<?php

namespace Tests\Feature\Insights;

use Illuminate\Support\Facades\DB;

/**
 * The reads a lecturer matrix test repeats on every door: the class drill-down as one comparison, the authority
 * grant that turns an allocation into a readable class, and the campus mutations a figure has to follow.
 */
trait LecturerMatrixAssertions
{
    /** The class drill-down, rebuilt from the rows: what it holds, who teaches it, its pods and its own log. */
    private function assertClassDoor(string $account, string $offering): void
    {
        $report = $this->data('/workload/classes/'.$offering)['report'];

        $this->assertSame($this->classDetails($offering), $this->detailsOf($report['class']));
        $this->assertSame($this->classTotals($offering), $report['totals']);
        $this->assertSame($this->allocationHolder($offering, $account), $report['allocation']);
        $this->assertSame($this->studyPods($offering), $report['groups']);
        $this->assertSame($this->monthLog($account, $offering), $report['activity']);
    }

    /** Grants the lecturer role over each named offering, which is what turns an allocation into a readable class. */
    private function authorise(string $login, string ...$handles): string
    {
        $account = $this->demoUser($login);

        foreach ($handles as $handle) {
            $this->artisan('authority:grant', [
                'user' => $account, 'role' => 'lecturer', 'scope' => 'offering:'.$this->campus($handle),
            ])->assertSuccessful();
        }

        $this->loginAs($login);

        return $account;
    }

    /**
     * @param  array<string, mixed>  $class
     * @return array<string, string>
     */
    private function detailsOf(array $class): array
    {
        return array_intersect_key($class, $this->classDetails($class['id']));
    }

    /**
     * @return array{offering: string, registers: int, uploads: int, marks: int} what this account saved on one class
     */
    private function monthLog(string $account, string $offering): array
    {
        $rows = $this->teachingActivity($account, now()->startOfMonth()->toDateString(), today()->toDateString(), $offering);
        $saved = $rows[0] ?? [];

        return [
            'offering' => $this->courseExternal($offering),
            'registers' => $saved['registers'] ?? 0,
            'uploads' => $saved['uploads'] ?? 0,
            'marks' => $saved['marks'] ?? 0,
        ];
    }

    private function courseExternal(string $offering): string
    {
        return (string) DB::table('offerings')->where('id', $offering)->value('external_offering_id');
    }

    /** The two marks a register must leave out: one excused, and every one saved on a class that was called off. */
    private function assertExcludedMarks(string $offering): void
    {
        $excused = DB::table('attendance as a')->join('classes as c', 'c.id', '=', 'a.class_id')
            ->where('c.offering_id', $offering)->where('a.status', 'excused')->count();
        $calledOff = DB::table('attendance as a')->join('classes as c', 'c.id', '=', 'a.class_id')
            ->where('c.offering_id', $offering)->where('c.status', 'cancelled')->count();

        $this->assertGreaterThan(0, $excused, 'No excused mark, so its exclusion from the counts proves nothing.');
        $this->assertGreaterThan(0, $calledOff, 'No mark on a called-off class, so its exclusion proves nothing.');
    }

    /**
     * @return array{0: list<string|int>, 1: list<list<string|int>>} the download's heading row and its parsed lines
     */
    private function csv(string $path): array
    {
        $body = $this->get($path)->assertOk()->streamedContent();
        $rows = array_values(array_filter(explode("\n", $body), fn (string $line): bool => $line !== ''));
        $lines = array_map(fn (string $line): array => array_map(
            fn (string $cell): string|int => is_numeric($cell) ? (int) $cell : $cell,
            str_getcsv($line, ',', '"', ''),
        ), $rows);

        return [array_shift($lines), array_values($lines)];
    }

    private function releaseWithheldResult(string $offering, string $officer): void
    {
        $grade = DB::table('grades as g')->join('enrolments as e', 'e.id', '=', 'g.enrolment_id')
            ->where('e.offering_id', $offering)->where('g.moderation_status', 'pending')->value('g.id');

        $this->assertSame(1, DB::table('grades')->where('id', $grade)->update([
            'moderation_status' => 'approved', 'approved_by' => $officer,
            'approved_at' => now(), 'published_at' => now(),
        ]), 'The campus holds no withheld result to release.');
    }

    /** The lecturer marks the class still on the calendar, which is the register the teaching log counts. */
    private function markScheduledClass(string $offering, string $author): void
    {
        $class = DB::table('classes')->where('offering_id', $offering)->where('status', 'scheduled')->value('id');
        $seat = $this->pod($offering)[1];

        $this->record('attendance', [
            'class_id' => $class, 'user_id' => $seat['user'], 'status' => 'absent',
            'method' => 'manual', 'recorded_by' => $author, 'recorded_at' => now(),
        ]);
    }
}
