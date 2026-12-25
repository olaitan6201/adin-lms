<?php

namespace Tests\Feature;

use App\Models\ClassSession;
use Carbon\CarbonImmutable;
use Tests\Support\ClassroomTestCase;

/**
 * A class is one moment, read in as many clocks as there are people.
 *
 * The desk labels a session in the institution's own clock because that is the clock the schedule form writes
 * against, and hands the instant beside it so every reader sees their own wall time for the same class. The
 * two only agree while the reader happens to live where the institution does, and a session that straddles a
 * clock change is the case where a label alone would be a lie: 90 real minutes can read as two and a half
 * hours of wall time, and only the carried instant says so.
 */
final class ClassroomViewerClockTest extends ClassroomTestCase
{
    /** New York spring-forward 2027 falls on 14 March; London's own change is a fortnight later. */
    private const DST_DAY = '2027-03-14';

    public function test_a_changed_session_hands_the_moment_every_viewer_clock_reads(): void
    {
        $this->academicUser();
        $session = $this->classSession();

        $before = $this->row($session);
        $this->assertSame('2026-12-01T09:00:00+00:00', $before['startsAt']);
        $this->assertSame('01 Dec 2026, 09:00', $before['starts']);

        $this->post($this->storeUrl($session), [
            ...$this->draft(),
            'date' => self::DST_DAY,
            'start' => '06:30',
            'title' => 'Week 3 seminar (moved)',
        ])->assertSessionHasNoErrors();

        $after = $this->row($session->fresh());
        $this->assertSame('2027-03-14T06:30:00+00:00', $after['startsAt']);
        $this->assertNotSame($before['startsAt'], $after['startsAt'], 'The moved session still hands its old moment.');
        $this->assertSame('14 Mar 2027, 06:30', $after['starts']);
        $this->assertSame('2027-03-14', $after['details']['date']);
        $this->assertSame('06:30', $after['details']['start']);
        $this->assertSame('90 min', $after['duration']);
    }

    public function test_one_row_reads_as_two_local_times_and_holds_the_clock_change_inside_the_session(): void
    {
        $this->academicUser();
        $session = $this->classSession();
        $this->post($this->storeUrl($session), [
            ...$this->draft(),
            'date' => self::DST_DAY,
            'start' => '06:30',
        ])->assertSessionHasNoErrors();

        $carried = CarbonImmutable::parse($this->row($session->fresh())['startsAt']);
        $minutes = (int) explode(' ', $this->row($session)['duration'])[0];

        $newYork = $carried->timezone('America/New_York');
        $london = $carried->timezone('Europe/London');
        $this->assertSame('2027-03-14 01:30 -0500', $newYork->format('Y-m-d H:i O'));
        $this->assertSame('2027-03-14 06:30 +0000', $london->format('Y-m-d H:i O'));
        $this->assertNotSame($newYork->format('H:i'), $london->format('H:i'));

        $ends = $newYork->addMinutes($minutes);
        $this->assertSame('2027-03-14 04:00 -0400', $ends->format('Y-m-d H:i O'));
        $this->assertSame(90, (int) $carried->diffInMinutes($carried->addMinutes($minutes)));
    }

    /**
     * The row the classroom desk hands for one session.
     *
     * @return array<string, mixed>
     */
    private function row(ClassSession $session): array
    {
        $rows = collect($this->get($this->deskUrl())->assertOk()->viewData('page')['props']['sessions']);

        return $rows->firstWhere('id', $session->id) ?? $this->fail("The desk does not list session {$session->id}.");
    }
}
