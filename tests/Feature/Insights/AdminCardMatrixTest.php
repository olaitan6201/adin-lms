<?php

namespace Tests\Feature\Insights;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * LMS-16-01's administration landing: every headline card, month-end series and faculty rollup on
 * /admin/overview is recounted from the departmental campus rows it reads, so a card that counts a draft
 * offering, a withdrawn seat, a class of another session or a suspended lecturer is refused by the data instead of
 * by a typed total. The same reads then run at each of the campus's three academic sessions, which is what makes
 * "the desk reports the running session" a claim the test can break.
 */
final class AdminCardMatrixTest extends InsightCase
{
    use AdminCardTotals;
    use AdminDecisionWitnesses;
    use DepartmentalCampus;

    public function test_the_landing_cards_are_the_campus_rows(): void
    {
        $this->departmentalCampus();
        $this->loginAs('officer');
        $session = $this->runningSession();
        $page = $this->data('/admin/overview')['overview'];
        $series = $this->adminSeries($session->id);

        $this->assertSame($session->label, $page['enrolment']['session'], 'The desk reports another session than the one that started last.');
        $this->assertStringContainsString($session->label, $page['description']);
        $this->assertSame($this->adminCards($session->id), array_column($page['tiles'], 'value', 'label'));
        $this->assertSame($this->adminDeltas($session->id), array_column($page['tiles'], 'delta', 'label'));
        $this->assertSame($series['values'], $page['enrolment']['values']);
        $this->assertSame($series['labels'], $page['enrolment']['labels']);
        $this->assertSame($series['periods'], $page['enrolment']['periods']);
        $this->assertSame($series['delivery'], $page['delivery']['values']);
        $this->assertSame($series['delivery_labels'], $page['delivery']['labels']);
        $this->assertSame($series['delivery_periods'], $page['delivery']['periods']);
        $this->assertSame($series['live'], $page['delivery']['live']);
        $this->assertSame([$series['values'], $series['delivery'], $series['lecturers'], $series['material']],
            array_map(fn (array $tile): array => $tile['spark']['values'], $page['tiles']), 'A spark line is not the series its card claims.');
        $this->assertSame($this->adminParticipation($session->id), $this->metrics($page));
        $this->assertSame($this->participationNote($this->adminParticipation($session->id)), $page['participation']['note']);
        $this->assertGreaterThan(1, (int) DB::table('academic_sessions')->where('starts_on', '<=', now('UTC')->toDateString())->count());
    }

    public function test_the_scoped_cards_move_when_the_session_changes(): void
    {
        $campus = $this->departmentalCampus();
        $this->loginAs('officer');
        $landing = $this->data('/admin/overview')['overview'];
        $demo = $this->assertReconciledSession((string) DB::table('academic_sessions')->where('label', '2026/2027')->value('id'));
        $closed = $this->assertReconciledSession($campus['closed']);

        $this->assertNotSame($this->cardMap($landing), $this->cardMap($demo), 'Switching the session left the scoped cards untouched.');
        $this->assertNotSame($this->cardMap($demo), $this->cardMap($closed));
        $this->assertNotSame($landing['participation']['metrics'], $demo['participation']['metrics']);
        $this->assertSame('DEMO 2024/2025', $closed['enrolment']['session'], 'A closed session was not named on the card it feeds.');
    }

    /**
     * A second faculty teaching the same session gives the rollup an average to trail, and one learner who
     * finished two of its lessons must still be counted as a single completion of the faculty.
     */
    public function test_a_second_faculty_of_the_session_shares_its_completion_average(): void
    {
        $campus = $this->departmentalCampus();
        $session = (string) $this->runningSession()->id;
        $this->campus['cross'] = $this->offer('DEMO-CSC900-2027-1', $this->catalogue(
            $campus['curriculum'], $campus['cs'], 'DEMO-CSC900', 'Cross-Faculty Seminar', 9, $campus['level'],
        ), $this->extraTerm($session), $campus['officer']);
        $lesson = $this->lesson($this->campus('cross'), 'Shared workshop');
        $second = $this->lesson($this->campus('cross'), 'Second workshop');
        $seats = [$this->seat($campus['ada'], 'cross'), $this->seat($campus['femi'], 'cross'), $this->seat($campus['tunde'], 'cross')];

        foreach ([$seats[0], $seats[1]] as $seat) {
            $this->finish($seat, $lesson);
        }

        $this->finish($seats[0], $second);
        $this->loginAs('officer');
        $page = $this->data('/admin/overview')['overview'];
        $shares = array_column($this->adminParticipation($session), 'value', 'label');

        $this->assertSame($this->adminParticipation($session), $this->metrics($page));
        $this->assertSame(67, $shares[$this->scienceName()] ?? null, 'Two completions of three seats is not the share the card states.');
        $this->assertSame(50, $shares['Engineering'] ?? null);
        $this->assertSame($this->participationNote($this->adminParticipation($session)), $page['participation']['note']);
        $this->assertStringContainsString('Engineering trails the faculty average by 9 points', $page['participation']['note']);
        $this->assertSame($this->adminCards($session), $this->cardMap($page), 'The cards disagree with the rows once a second faculty teaches the session.');
        $this->assertSame('75%', $this->cardMap($page)['Material completed'], 'Three covered modules of four is not the rate the card prints.');
    }

    public function test_a_lecturer_of_an_unapproved_offering_is_not_counted_as_active(): void
    {
        $campus = $this->departmentalCampus();
        $session = (string) $this->runningSession()->id;
        $this->unapprovedLecturer($campus['draft'], $campus['ee']);
        $this->loginAs('officer');
        $page = $this->data('/admin/overview')['overview'];
        $tiles = $this->cardMap($page);

        $this->assertSame($this->adminCards($session), $tiles, 'A class still awaiting approval made its lecturer active.');
        $this->assertSame('2', $tiles['Active lecturers'], 'The card counts a lecturer no published class of the session holds.');
        $this->assertSame($this->adminSeries($session)['lecturers'], $page['tiles'][2]['spark']['values'], 'The lecturer series counted the unapproved class.');
    }

    /** One learner who finished two lessons of the same class is one completion of that faculty, not two. */
    public function test_a_learner_who_finished_two_lessons_is_counted_once(): void
    {
        $campus = $this->departmentalCampus();
        $session = (string) $this->runningSession()->id;
        $seat = (string) DB::table('lesson_progress as lp')->join('enrolments as e', 'e.id', '=', 'lp.enrolment_id')
            ->whereNotNull('lp.completed_at')->where('e.offering_id', $campus['live'])->value('e.id');
        $this->finish($seat, $this->lesson($campus['live'], 'Third lecture'));
        $this->loginAs('officer');
        $page = $this->data('/admin/overview')['overview'];
        $cards = $this->cardMap($page);

        $this->assertSame($this->adminCards($session), $cards, 'The cards count one learner twice.');
        $this->assertSame('67%', $cards['Material completed'], 'Two covered modules of three is not the rate the card rounds to.');
        $this->assertSame($this->adminParticipation($session), $this->metrics($page));
        $this->assertSame(50, array_column($this->adminParticipation($session), 'value', 'label')['Engineering'] ?? null,
            'A faculty share counts lessons finished rather than learners.');
    }

    public function test_the_landing_is_filtered_by_a_session_only_and_by_one_that_exists(): void
    {
        $campus = $this->departmentalCampus();
        $this->loginAs('officer');

        $this->get('/admin/overview?session='.Str::uuid7())->assertNotFound();
        $this->getJson('/admin/overview?offering='.$campus['live'])->assertUnprocessable();
        $this->getJson('/admin/overview?family=institution-usage')->assertUnprocessable();
        $this->get('/admin/overview?term='.$campus['termRunning'])->assertOk();
    }

    /**
     * Every scoped card of one session, compared to the rows that session holds.
     *
     * @return array<string, mixed> the page the assertions read, so the caller can compare sessions
     */
    private function assertReconciledSession(string $session): array
    {
        $series = $this->adminSeries($session);
        $page = $this->data('/admin/overview?session='.$session)['overview'];

        $this->assertSame($this->adminCards($session), array_column($page['tiles'], 'value', 'label'), 'The '.$page['enrolment']['session'].' cards disagree with their rows.');
        $this->assertSame($this->adminDeltas($session), array_column($page['tiles'], 'delta', 'label'));
        $this->assertSame($this->deltaLabel($session), array_column($page['tiles'], 'deltaLabel', 'label')['Registered students']);
        $this->assertSame($this->participationNote($this->adminParticipation($session)), $page['participation']['note']);
        $this->assertSame($series['values'], $page['enrolment']['values']);
        $this->assertSame($series['delivery'], $page['delivery']['values']);
        $this->assertSame($series['live'], $page['delivery']['live']);
        $this->assertSame($this->adminParticipation($session), $this->metrics($page));

        return $page;
    }

    /** @param array<string, mixed> $page @return list<array{label: string, value: int}> the rollup without its presentation colour */
    private function metrics(array $page): array
    {
        return array_map(
            fn (array $metric): array => ['label' => $metric['label'], 'value' => $metric['value']],
            $page['participation']['metrics'],
        );
    }

    /** @param array<string, mixed> $page @return array<string, string|null> the four cards, keyed by label */
    private function cardMap(array $page): array
    {
        return array_column($page['tiles'], 'value', 'label');
    }
}
