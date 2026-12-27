<?php

namespace Tests\Feature\Insights;

use App\Enums\OfferingStatus;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * LMS-16-01's decision cards: the papers still open to each cohort, the objective coverage of the bank, the
 * decisions waiting on the institution and the day's recorded activity are all recounted from the campus rows.
 * The four cards advertise a window each — a closed paper is not upcoming, a marked later revision is not
 * pending, an entry older than a day is not recent and a bank question is counted at its newest revision — so
 * each case plants the row the card has to leave out as well as the ones it has to keep.
 */
final class AdminQueueMatrixTest extends InsightCase
{
    use AdminDecisionWitnesses;
    use AdminQueueQueries;
    use DepartmentalCampus;

    public function test_the_paper_and_bank_cards_are_the_campus_rows(): void
    {
        $campus = $this->departmentalCampus();
        $this->plantBank($this->courseOf($campus['live']), 'EE', ['essay', 'true_false', 'short_answer', 'programming']);
        $this->plantBank($this->courseOf($campus['archive']), 'CS', ['mcq', 'gap_fill']);
        $this->openPaper($campus['live'], 'Mid-session paper', now('UTC')->addHours(4), now('UTC')->addDays(3));
        $this->openPaper($campus['live'], 'Concluded paper', now('UTC')->subDays(4), now('UTC')->subDay());
        $this->loginAs('officer');
        $examinations = $this->data('/admin/overview')['overview']['examinations'];
        $expected = $this->adminExams((string) $this->runningSession()->id);

        $this->assertTrue($examinations['available']);
        $this->assertSame($expected, $examinations['exams']);
        $this->assertCount(2, $expected, 'The running session does not hold two open papers.');
        $this->assertSame(['Open', 'Scheduled'], array_column($expected, 'status'), 'A paper that has not opened yet is listed as one the cohort can sit.');
        $this->assertNotContains('Concluded paper', array_column($expected, 'title'), 'A paper whose window has passed is still called upcoming.');
        $this->assertSame($this->examSubtitle(count($expected)), $examinations['subtitle']);
        $bank = $this->bankValues(null);
        $this->assertSame($bank, array_column($examinations['bank'], 'value', 'label'));
        $this->assertSame(['Objective', 'Short answer', 'Other'], array_keys($bank));
        $this->assertArrayNotHasKey('Essay', $bank, 'A re-saved question is still counted at its first revision.');
        $this->assertStringNotContainsString('private-key', json_encode($examinations, JSON_THROW_ON_ERROR));
        $this->assertStringNotContainsString('Private prompt', json_encode($examinations, JSON_THROW_ON_ERROR));

        foreach ($expected as $row) {
            $this->assertMatchesRegularExpression('/· \d+ candidates$/', $row['meta'], 'The paper card does not name its cohort: '.$row['meta']);
        }
    }

    public function test_a_session_filter_narrows_the_papers_and_the_bank(): void
    {
        $campus = $this->departmentalCampus();
        $this->plantBank($this->courseOf($campus['live']), 'EE', ['essay', 'true_false', 'short_answer']);
        $this->plantBank($this->courseOf($campus['archive']), 'CS', ['mcq']);
        $this->loginAs('officer');
        $closed = $this->data('/admin/overview?session='.$campus['closed'])['overview']['examinations'];
        $running = $this->data('/admin/overview?session='.$this->runningSession()->id)['overview']['examinations'];

        $runningId = (string) $this->runningSession()->id;
        $this->assertSame($this->adminExams($campus['closed']), $closed['exams']);
        $this->assertSame($this->publishedExternals($campus['closed']), array_map(
            fn (array $row): string => Str::before($row['meta'], ' · '), $closed['exams'],
        ));
        $this->assertSame($this->examSubtitle(count($closed['exams'])), $closed['subtitle']);
        $this->assertSame($this->examSubtitle(count($running['exams'])), $running['subtitle']);
        $this->assertSame($this->bankValues($campus['closed']), array_column($closed['bank'], 'value', 'label'));
        $this->assertSame($this->bankValues($runningId), array_column($running['bank'], 'value', 'label'));
        $this->assertNotSame(array_keys($this->bankValues($campus['closed'])), array_keys($this->bankValues($runningId)),
            'The bank card served one session for every session.');
    }

    public function test_the_approval_rows_name_who_asked_and_for_how_long(): void
    {
        // The row's age is printed to the second from the live clock, so a draft created "now" reads as nothing
        // waited while one second has not yet passed and as a second once it has. A desk that rendered slowly
        // enough to cross that boundary — a server engine does — answered `0 seconds` against a row the
        // expectation had already read as `1 second`. Both are read at one instant here.
        $this->travelTo(now('UTC'));
        $this->departmentalCampus();
        $this->loginAs('officer');
        $pending = $this->pendingResults(null)->pluck('id')->values();
        $lecturer = $this->campus('user-eelect');
        $officer = $this->campus('officer');
        $this->assertGreaterThanOrEqual(2, $pending->count(), 'One withheld result cannot reconcile the desk.');
        $this->seedTrail($pending[0], $officer, now('UTC')->subDays(4));
        $this->seedTrail($pending[0], $lecturer, now('UTC')->subDays(2));
        $this->seedTrail($pending[1], $officer, now('UTC')->subHours(6));
        $rows = $this->data('/admin/overview')['overview']['approvals'];
        $byTitle = collect($rows)->keyBy('href');

        $this->assertSame($this->adminQueue(null), $rows, 'The decision desk disagrees with the rows it waits on.');
        $this->assertSame('Dr Emeka Engineering', $byTitle[route('assessment.evidence', $pending[0], false)]['requestedBy'],
            'The oldest audit entry answered for the newest one.');
        $this->assertSame('2 days', $byTitle[route('assessment.evidence', $pending[0], false)]['waiting']);
        $this->assertSame('high', $byTitle[route('assessment.evidence', $pending[0], false)]['level']);
        $this->assertSame('normal', $byTitle[route('assessment.evidence', $pending[1], false)]['level']);
        $this->assertSame(['Result moderation', 'Draft offering'], collect($rows)->unique('status')->pluck('status')->all());
        $this->assertGreaterThan(1, count($byTitle), 'One queue row cannot reconcile a decision desk.');

        foreach ($rows as $row) {
            $this->get($row['href'])->assertOk();
        }
    }

    public function test_the_activity_card_is_the_newest_six_entries_of_the_day(): void
    {
        $campus = $this->departmentalCampus();
        $actor = $this->campus('user-eelect');
        $front = Carbon::parse(DB::table('audit_logs')->max('occurred_at'), 'UTC');
        $stale = $this->log($actor, 'archive.retreived', 'offerings:'.$campus['archive'], $front->copy()->subHours(30));
        $older = [];

        foreach (range(1, 8) as $index) {
            $older[] = $this->log($actor, 'report.viewed', 'overview:'.$index, $front->copy()->addMinutes(22 - (2 * $index)));
        }

        $latest = $this->log($actor, 'report.viewed', 'overview:handover', $front->copy()->addMinutes(23), 'Handed the desk to the bursar');
        $this->travelTo($front->copy()->addMinutes(30));
        $this->loginAs('officer');
        $rows = $this->data('/admin/overview')['overview']['activity'];

        $this->assertSame($this->adminActivity(), $rows, 'The activity feed disagrees with the audit trail.');
        $this->assertSame($latest, $rows[0]['id'], 'The newest entry is not first in the feed.');
        $this->assertSame('Handed the desk to the bursar', $rows[0]['action'], 'An entry written with its own wording shows the action code.');
        $this->assertSame('Dr Emeka Engineering', $rows[0]['who']);
        $this->assertSame('Report Viewed', $rows[1]['action'], 'An entry without wording of its own is not labelled from its action code.');
        $this->assertCount(6, $rows, 'The feed does not stop at six entries.');
        $this->assertNotContains($stale, array_column($rows, 'id'), 'An entry older than a day is still called recent.');
        $this->assertContains($older[4], array_column($rows, 'id'), 'The feed dropped an entry inside its own limit.');
        $this->assertNotContains($older[5], array_column($rows, 'id'), 'The feed printed an entry the limit should have dropped.');
    }

    /** @return list<string> the classes the session publishes, in the order the card prints them */
    private function publishedExternals(string $session): array
    {
        return $this->sessionScope($session)->where('o.status', OfferingStatus::Published->value)
            ->orderBy('o.external_offering_id')->pluck('o.external_offering_id')->all();
    }

    /** @return array<string, int> the bank card as the landing labels it, without the presentation colour */
    private function bankValues(?string $session): array
    {
        return array_column($this->questionBank($session), 'value', 'label');
    }

    public function test_a_feed_with_room_still_stops_at_the_day(): void
    {
        $campus = $this->departmentalCampus();
        $actor = $this->campus('user-eelect');
        $this->travelTo(Carbon::parse(DB::table('audit_logs')->max('occurred_at'), 'UTC')->addDays(3));
        $held = [
            $this->log($actor, 'report.viewed', 'overview:recent', now('UTC')->subHours(2)),
            $this->log($actor, 'report.viewed', 'overview:morning', now('UTC')->subHours(9)),
            $this->log($actor, 'archive.retreived', 'offerings:'.$campus['archive'], now('UTC')->subHours(20)),
        ];
        $gone = $this->log($actor, 'report.viewed', 'overview:old', now('UTC')->subHours(26));
        $this->loginAs('officer');
        $rows = $this->data('/admin/overview')['overview']['activity'];

        $this->assertSame($this->adminActivity(), $rows, "The feed is not the day's audit trail.");
        $this->assertCount(3, $rows, 'An entry older than a day was called recent even though the feed had room for it.');
        $this->assertSame($held, array_column($rows, 'id'), 'The recent entries are not newest first.');
        $this->assertNotContains($gone, array_column($rows, 'id'));
    }
}
