<?php

namespace Tests\Feature\Insights;

use App\Models\Lecturer;
use App\Models\TeachingAllocation;
use App\Models\User;

/**
 * LMS-15-01's lecturer doors: both workload doors, the class roster, the attendance download and the staff
 * teaching log are rebuilt from the campus rows for two of one lecturer's offerings, so a figure that counts a
 * seat nobody enrolled in that class, credits a mark another lecturer saved, or lists a class the account was
 * never granted is refused by the data rather than by a typed total. The other half shows a second lecturer's
 * figures stay their own, and that an allocation without the matching authority grant opens neither door.
 */
final class LecturerReportMatrixTest extends InsightCase
{
    use DepartmentalActivityQueries;
    use DepartmentalCampus;
    use DepartmentalLecturerQueries;
    use DepartmentalRegisterQueries;
    use LecturerMatrixAssertions;

    public function test_the_workload_doors_are_the_campus_rows(): void
    {
        $campus = $this->departmentalCampus();
        $account = $this->authorise('eelect', 'live', 'draft', 'archive');
        $terms = $this->lecturerTerms($account);
        $workload = $this->data('/workload')['workload'];
        $running = $this->lecturerClasses($account, $terms[0]['id']);

        $this->assertSame($terms, $workload['terms'], 'The desk offers other terms than its classes hold.');
        $this->assertSame($terms[0]['id'], $workload['selected_term']);
        $this->assertSame(['DEMO-EE201', 'DEMO-EE202'], array_column($running, 'code'));
        $this->assertSame($running, array_map($this->detailsOf(...), $workload['classes']));
        $this->assertSame($this->workloadTotals($account, $terms[0]['id']), $workload['totals']);

        foreach ($workload['classes'] as $class) {
            $this->assertSame($this->classTotals($class['id']), $class['totals'], 'The '.$class['code'].' totals disagree with its seats.');
            $this->assertSame(route('workload.show', $class['id']), $class['report_url']);
        }

        $closed = $this->data('/workload?term='.$terms[1]['id'])['workload'];

        $this->assertSame(['DEMO-CSC103'], array_column($closed['classes'], 'code'));
        $this->assertSame($this->classTotals($campus['archive']), $closed['classes'][0]['totals']);
        $this->assertSame(2, $closed['totals']['completed'], 'The closed term holds other than two finished seats.');

        foreach (['live', 'archive'] as $handle) {
            $this->assertClassDoor($account, $campus[$handle]);
        }
    }

    public function test_the_roster_and_register_doors_are_the_campus_rows(): void
    {
        $campus = $this->departmentalCampus();
        $this->authorise('eelect', 'live', 'draft');
        $this->assertGreaterThan(1, count($this->attendanceLines($campus['live'])), 'One register line proves nothing.');

        foreach (['live', 'draft'] as $handle) {
            $offering = $campus[$handle];
            $roster = $this->data('/lecturer/courses/'.$offering.'/roster');

            $this->assertSame($this->rosterLines($offering), $roster['roster'], 'The '.$handle.' roster disagrees with its seats.');
            $this->assertSame($this->classDetails($offering)['title'], $roster['title']);

            [$headings, $lines] = $this->csv('/lecturer/attendance/'.$offering.'/report');

            $this->assertSame(['Course', 'Student', 'Matric', 'Present', 'Absent', 'Total', 'Percentage', 'Standing'], $headings);
            $this->assertSame($this->attendanceLines($offering), $lines, 'The '.$handle.' register disagrees with its marks.');
            $this->assertSame(['33%', '75%'], array_column($lines, 6), 'The '.$handle.' marks miss the boundary or the excused seat.');
            $this->assertSame(['Below threshold', 'Good'], array_column($lines, 7));
            $this->assertExcludedMarks($offering);
        }

        $this->loginAs('officer');
        $window = '?from='.now()->startOfMonth()->toDateString().'&until='.today()->toDateString();
        $rows = $this->data('/staff/'.$campus['eelect'].'/activity'.$window)['rows'];

        $this->assertSame($this->teachingActivity($campus['user-eelect'], now()->startOfMonth()->toDateString(), today()->toDateString()), $rows);
        $this->assertSame(['DEMO-CSC103-2024-1', 'DEMO-EE201-2027-1', 'DEMO-EE202-2027-1'], array_column($rows, 'offering'),
            'The teaching log is attributed to the account that saved the row, not to the classes it may open.');
        $this->assertGreaterThan(1, max(array_column($rows, 'marks')), 'One mark per offering cannot reconcile a teaching log.');
    }

    public function test_a_second_lecturer_counts_their_own_classes_alone(): void
    {
        $campus = $this->departmentalCampus();
        $this->authorise('eelect', 'live', 'draft', 'archive');
        $mine = $this->data('/workload')['workload'];
        $this->loginAs('lecturer');
        $theirs = $this->data('/workload')['workload'];
        $term = $this->lecturerTerms($this->campus('lecturer'))[0]['id'];

        $this->assertNotSame([0, 0, 0, 0], array_values($mine['totals']), 'The first lecturer holds an empty workload.');
        $this->assertNotSame(array_values($mine['totals']), array_values($theirs['totals']), 'Two lecturers reported one workload.');
        $this->assertNotContains($campus['live'], array_column($theirs['classes'], 'id'), 'A lecturer saw a class they were never granted.');
        $this->assertSame($this->lecturerClasses($this->campus('lecturer'), $term), array_map($this->detailsOf(...), $theirs['classes']));
        $this->assertSame($this->workloadTotals($this->campus('lecturer'), $term), $theirs['totals']);

        $other = $theirs['classes'][0]['id'];
        $this->loginAs('eelect');
        $this->get('/workload/classes/'.$other)->assertForbidden();
        $this->get('/lecturer/courses/'.$other.'/roster')->assertForbidden();
        $this->loginAs('lecturer');
        $this->get('/workload/classes/'.$campus['live'])->assertForbidden();
        $this->get('/lecturer/courses/'.$campus['live'].'/roster')->assertForbidden();
    }

    public function test_an_allocation_without_the_offering_grant_opens_neither_door(): void
    {
        $campus = $this->departmentalCampus();
        $stranger = User::factory()->create();
        $lecturer = Lecturer::factory()->create(['user_id' => $stranger->id, 'department_id' => $campus['ee']]);
        TeachingAllocation::factory()->create(['lecturer_id' => $lecturer->id, 'offering_id' => $campus['live']]);
        $this->actingAs($stranger)->withSession(['security.mfa_user' => $stranger->id]);

        $this->assertSame([], $this->lecturerTerms((string) $stranger->id), 'An ungranted allocation reads as a class.');
        $this->assertSame([], $this->data('/workload')['workload']['classes']);
        $this->get('/workload/classes/'.$campus['live'])->assertForbidden();
        $this->get('/lecturer/courses/'.$campus['live'].'/roster')->assertForbidden();
    }

    public function test_a_mark_one_lecturer_saves_moves_only_their_own_figures(): void
    {
        $campus = $this->departmentalCampus();
        $account = $this->authorise('eelect', 'live', 'draft');
        $before = $this->data('/workload')['workload']['classes'];
        $logged = $this->monthLog($account, $campus['live']);
        $this->loginAs('lecturer');
        $theirs = $this->data('/workload')['workload']['totals'];
        $this->releaseWithheldResult($campus['live'], $campus['officer']);
        $this->markScheduledClass($campus['live'], $account);
        $this->loginAs('eelect');
        $after = $this->data('/workload')['workload']['classes'];

        $this->assertSame($this->classTotals($campus['live']), $after[0]['totals'], 'A released result left the class totals untouched.');
        $this->assertGreaterThan($before[0]['totals']['released_results'], $after[0]['totals']['released_results']);
        $this->assertSame($this->attendanceLines($campus['live']), $this->csv('/lecturer/attendance/'.$campus['live'].'/report')[1]);
        $this->assertGreaterThan($logged['registers'], $this->monthLog($account, $campus['live'])['registers']);
        $this->assertSame($before[1], $after[1], 'A mark on one class moved another class.');
        $this->assertClassDoor($account, $campus['live']);
        $this->loginAs('lecturer');
        $this->assertSame($theirs, $this->data('/workload')['workload']['totals'], 'A second lecturer inherited the mark.');
    }
}
