<?php

namespace Tests\Feature\Insights;

use Illuminate\Support\Facades\DB;

/**
 * LMS-16-02's lecturer desk: the four cards on /lecturer/overview are recounted from the campus rows the account
 * holds, and each card's own drill-down is read back to show the same rows sit behind both surfaces. A lecturer
 * with nothing allocated, and a seat the institution withdraws, are the two states a card has to follow.
 *
 * No expectation here is taken from LecturerOverview*, LecturerCourses* or the workload reads — the desk is
 * compared to LecturerDeskQueries, which reads the tables.
 */
final class LecturerDeskMatrixTest extends InsightCase
{
    use DepartmentalCampus;
    use LecturerDeskQueries;
    use LecturerDeskReconciliation;
    use LecturerMatrixAssertions;
    use RoleDeskWitnesses;

    /**
     * The campus in the state both cards have to answer for: work in the queue that is not all new, a result
     * released in an earlier week, a session owed a recording and one already recorded, and a released result
     * the office has recalled for correction.
     */
    private function plantLecturerWitnesses(): void
    {
        $this->departmentalCampus();
        $this->fileUnmarkedWork();
        $this->releaseAnEarlierResult();
        $this->missAClassWithoutRecording();
        $this->publishAClassRecording();
        $this->recallAReleasedResult('ada', 'live');
        $this->authorise('eelect', 'live', 'draft', 'archive');
    }

    public function test_the_landing_cards_are_the_campus_rows(): void
    {
        $this->plantLecturerWitnesses();
        $tiles = $this->assertDeskMatches()['tiles'];

        $this->assertSame(['2', '4'], [$tiles[0]['value'], $tiles[0]['figure']], 'Two classes of two seats is not the card the campus holds.');
        $this->assertSame('2', $tiles[1]['value'], 'Nothing is filed without a mark, so the queue card proves nothing.');
        $this->assertSame('1 arrived in the last 24 hours', $tiles[1]['change'], 'A filing two days old was counted as new.');
        $this->assertSame('1', $tiles[2]['figure'], 'A class that ended with no recording is not owed a publish.');
        $this->assertSame('57.50', $tiles[3]['value'], 'The mean of the released results is not what the card prints.');
        $this->assertSame([44.0, 71.0], $tiles[3]['spark']['values'], 'The weekly series does not hold the two release weeks.');
        $this->assertStringContainsString('2 submissions are waiting for a mark', $this->data('/lecturer/overview')['overview']['description']);
    }

    public function test_each_card_opens_a_drill_down_of_the_same_rows(): void
    {
        $this->plantLecturerWitnesses();
        $landing = $this->data('/lecturer/overview')['overview'];
        $desk = $this->data('/lecturer/courses')['courses'];
        $owed = $this->deskRecordings($this->assertDeskMatches()['ids']);

        $this->assertCount(2, $landing['courses']);
        $this->assertSame('DEMO-EE201', $landing['courses'][0]['code']);
        $this->assertSame('4', $desk['workload'][3]['value'], 'The register supervises a different cohort than its card counted.');
        $this->assertSame(4, $desk['students']['total']);
        $this->assertNotEmpty($owed, 'No class ended without a recording, so the publish figure proves nothing.');

        foreach ($owed as $class) {
            $this->assertContains($class['id'], $this->registerIds($class['offering']), 'A class owed a publish is missing from its own register.');
            $this->assertSame('Missed clinic', (string) DB::table('classes')->where('id', $class['id'])->value('title'));
        }
    }

    public function test_a_lecturer_without_an_allocation_reads_the_empty_copy_on_both_surfaces(): void
    {
        $this->departmentalCampus();
        $this->loginAs($this->hireAnIdleLecturer());
        $landing = $this->data('/lecturer/overview')['overview'];
        $desk = $this->data('/lecturer/courses')['courses'];
        $scanned = $this->scannedDesk('novice');

        $this->assertSame('No teaching allocations are recorded for you this semester.', $landing['description']);
        $this->assertSame('No courses are allocated to you this semester.', $desk['description']);
        $this->assertSame($scanned['tiles'], $this->tilesOf($landing['tiles']));
        $this->assertSame([null, null, null, null], array_column($scanned['tiles'], 'spark'));
        $this->assertSame(['0', '0', '0', null], array_column($scanned['tiles'], 'value'));
        $this->assertSame([], $landing['courses']);
        $this->assertSame([], $landing['upcoming']);
        $this->assertSame([], $landing['marking']);
        $this->assertSame(0, $landing['markingNew']);
        $this->assertSame('No released results yet', $landing['performance']['subtitle']);
        $this->assertSame([0, 0], array_values($desk['counts']));
        $this->assertSame('', $desk['courseBadge']);
        $this->assertSame([], $desk['courses']);
        $this->assertSame([], $desk['workload']);
        $this->assertNull($desk['students'], 'The register band chart counted a cohort the lecturer does not hold.');
    }

    public function test_withdrawing_a_seat_moves_the_landing_and_its_drill_down(): void
    {
        $campus = $this->departmentalCampus();
        $this->plantLecturerWitnesses();
        $withdrawn = $this->learnerName('femi');
        $listed = $this->gradebookNames($campus['live']);
        $before = $this->assertDeskMatches();
        $this->withdrawSeat('femi', 'live');
        $after = $this->assertDeskMatches();
        $desk = $this->data('/lecturer/courses')['courses'];
        $register = $this->data('/lecturer/attendance/'.$campus['live'])['desk'];

        $this->assertNotEquals($before['tiles'], $after['tiles'], 'The cards did not move when a seat was withdrawn.');
        $this->assertSame('4', $before['tiles'][0]['figure']);
        $this->assertSame('3', $after['tiles'][0]['figure'], 'A withdrawn seat is still counted as a student.');
        $this->assertSame([2, 3], array_values($desk['counts']), 'The course register kept the withdrawn seat.');
        $this->assertSame([1, 2], array_column($desk['courses'], 'enrolled'), 'A register row kept the withdrawn seat.');
        $this->assertCount(1, $register['learners'], 'The class register still marks attendance for a withdrawn seat.');
        $this->assertContains($withdrawn, $listed);
        $this->assertNotContains($withdrawn, $this->gradebookNames($campus['live']), 'The gradebook still lists a learner the institution withdrew.');
        $this->assertContains($withdrawn, $this->gradebookNames($campus['draft']), 'The register of a course she is not withdrawn from lost her.');
        $this->assertSame('57.50', $before['tiles'][3]['value']);
        $this->assertSame([44.0, 71.0], $before['tiles'][3]['spark']['values']);
        $this->assertSame($before['tiles'][3]['value'], $after['tiles'][3]['value'], 'A withdrawal from one course dropped her released result from another.');
    }
}
