<?php

namespace Tests\Feature\Insights;

/**
 * LMS-16-02's learner desk: the four cards on /student/overview are recounted from the campus rows the account
 * holds, and each card's own drill-down is read back to show the same rows sit behind both surfaces. A learner
 * on no register, and a seat the institution withdraws, are the two states a card has to follow.
 *
 * No expectation here is taken from StudentOverview*, StudentCourses* or StudentAssignments* — the desk is
 * compared to StudentDeskQueries, which reads the tables.
 */
final class StudentDeskMatrixTest extends InsightCase
{
    use DepartmentalCampus;
    use RoleDeskWitnesses;
    use StudentDeskQueries;
    use StudentDeskReconciliation;

    public function test_the_landing_cards_are_the_campus_rows(): void
    {
        $this->plantLearnerWitnesses();
        $scanned = $this->assertStudentDeskMatches()['scanned'];
        $tiles = $scanned['tiles'];

        $this->assertSame(['4', '3', '1'], [$tiles[0]['value'], $tiles[1]['value'], $tiles[2]['value']]);
        $this->assertSame('12 units', $tiles[0]['changeLabel'], 'Four three-unit courses do not add up to the units the card prints.');
        $this->assertSame(['+3', 'up', 'this week'], [$tiles[1]['change'], $tiles[1]['changeTone'], $tiles[1]['changeLabel']]);
        $this->assertSame('1 due in 2 days', $tiles[2]['changeLabel'], 'The owed task is not the one the anti-join leaves.');
        $this->assertSame(['22%', '-3%', 'down'], [$tiles[3]['value'], $tiles[3]['change'], $tiles[3]['changeTone']],
            'Two marks of the nine that happened this semester is not what the card prints.');
        $this->assertStringContainsString('1 assignment outstanding, 1 due in 2 days', $scanned['description']);
    }

    public function test_each_card_opens_a_drill_down_of_the_same_rows(): void
    {
        $this->plantLearnerWitnesses();
        $scanned = $this->assertStudentDeskMatches()['scanned'];

        $this->assertCount(4, $scanned['rows']);
        $this->assertSame('DEMO-CSC101', $scanned['rows'][0]['code']);
        $this->assertSame([33, 0, 50, 50], array_column($scanned['rows'], 'progress'), 'The bar is not the lessons finished over the lessons open.');
        $this->assertSame((int) $scanned['tiles'][2]['value'], $this->assertBoardMatches($scanned),
            'The board holds other work than the card counted.');

        $meters = $this->assertAttendanceMatches('ada', $scanned, $scanned['ids']);

        $this->assertSame([20, 25], array_values($meters), 'A course meter is not the marks its own register holds.');
        $this->assertSame(9, $scanned['sessions']['total']);
        $this->assertSame(2, $scanned['sessions']['present']);
    }

    public function test_a_learner_on_no_register_reads_the_empty_copy_on_every_surface(): void
    {
        $this->departmentalCampus();
        $this->loginAs($this->enrolAnIdleLearner());
        $landing = $this->data('/student/overview')['overview'];
        $register = $this->data('/student/courses')['courses'];
        $board = $this->data('/student/assignments')['assignments'];
        $results = $this->data('/student/results')['results'];
        $scanned = $this->scannedStudentDesk('ghost');

        $this->assertSame('No registered course is published to you yet.', $landing['description']);
        $this->assertSame('No registered course is published to you yet.', $register['description']);
        $this->assertSame($scanned['tiles'], $this->tilesOf($landing['tiles']));
        $this->assertSame(['0', '0', '0', null], array_column($scanned['tiles'], 'value'));
        $this->assertSame(['0 units', 'none this week', 'Nothing outstanding', '0 sessions recorded'],
            array_column($scanned['tiles'], 'changeLabel'));
        $this->assertSame([], $landing['courses']);
        $this->assertSame([], $landing['pending']);
        $this->assertSame('No assignment has been set on the courses you are registered for yet.', $board['description']);
        $this->assertSame(0, $board['outstanding']);
        $this->assertSame([], $board['rows']);
        $this->assertSame('No published result has been released to you yet.', $results['description']);
        $this->assertSame(0, $results['released']);
        $this->assertSame('0', $results['tiles'][1]['value'], 'The standing counted units the learner holds no seat in.');
    }

    public function test_withdrawing_a_seat_moves_the_landing_and_its_drill_down(): void
    {
        $campus = $this->departmentalCampus();
        $this->fileUnmarkedWork();
        $this->oweALearnerAnAbsence();
        $this->loginAs('ada');
        $this->assertStudentDeskMatches();
        $before = $this->scannedStudentDesk('ada');
        $this->withdrawSeat('ada', 'live');
        $after = $this->assertStudentDeskMatches()['scanned'];
        $board = $this->data('/student/assignments')['assignments'];
        $results = $this->data('/student/results')['results'];
        $player = $this->get('/student/courses/'.$campus['live']);

        $this->assertSame(['4', '12 units', '3', '22%'], $this->pinned($before));
        $this->assertSame(['3', '9 units', '2', '20%'], $this->pinned($after), 'A withdrawn seat is still counted by the cards.');
        $this->assertSame('-3%', $before['tiles'][3]['change']);
        $this->assertSame('-5%', $after['tiles'][3]['change'], 'The roll-up kept the withdrawn course\'s marks in its denominator.');
        $this->assertSame(['DEMO-CSC101', 'DEMO-CSC102', 'DEMO-CSC103'], array_column($after['rows'], 'code'));
        $this->assertSame('Two assignments across one registered course, one outstanding.', $board['description']);
        $this->assertSame(['DEMO-CSC103', 'DEMO-CSC103'], array_column($board['rows'], 'code'), 'The board still lists a withdrawn course.');
        $this->assertStringContainsString('Two published results', $results['description']);
        $this->assertSame('12', $results['tiles'][1]['value'], 'The standing still counts the withdrawn seat\'s units.');
        $this->assertSame(404, $player->getStatusCode(), 'A withdrawn learner can still open the course player.');
        $this->assertContains('DEMO-EE202', array_values($this->studentCourses('ada', true)['codes']), 'The academic record dropped a seat that was never withdrawn.');
    }

    /** @return array<string, mixed> the four card values, with the units the courses card carries */
    private function pinned(array $scanned): array
    {
        return [$scanned['tiles'][0]['value'], $scanned['tiles'][0]['changeLabel'],
            $scanned['tiles'][1]['value'], $scanned['tiles'][3]['value']];
    }

    /** The campus in a state where no card is zero and no card equals its neighbour by accident. */
    private function plantLearnerWitnesses(): void
    {
        $this->departmentalCampus();
        $this->fileUnmarkedWork();
        $this->oweALearnerAnAbsence();
        $this->loginAs('ada');
    }
}
