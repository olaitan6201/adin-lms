<?php

namespace Tests\Feature\Student;

use App\Models\Student;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Insights\AssessmentFixture;

/**
 * The learner's calendar desk: the dates their own registrations carry, the institutional dates that name
 * their courses, and the absence of a door that would ask them to record a date.
 */
final class StudentCalendarTest extends StudentOverviewCase
{
    use AssessmentFixture;

    public function test_the_desk_lists_this_learners_teaching_and_assessment_dates_alone(): void
    {
        $ada = $this->loginAs('ada');
        $csc101 = $this->offeringId('DEMO-CSC101-2026-1');
        $this->assessmentFixture($ada);
        $clinic = $this->record('classes', ['offering_id' => $csc101, 'title' => 'Clinic walkthrough', 'status' => 'scheduled',
            'starts_at' => now()->addDays(3)->setTime(10, 30), 'ends_at' => now()->addDays(3)->setTime(11, 30)]);
        $this->record('classes', ['offering_id' => $csc101, 'title' => 'Cancelled briefing', 'status' => 'cancelled',
            'starts_at' => now()->addDays(4), 'ends_at' => now()->addDays(4)]);
        $this->record('classes', ['offering_id' => $this->offeringId('DEMO-CSC101-2026-2'), 'title' => 'Another cohort',
            'status' => 'scheduled', 'starts_at' => now()->addDays(3), 'ends_at' => now()->addDays(3)]);

        $events = $this->data('/calendar')['events'];
        $titles = array_column($events, 'title');
        $row = collect($events)->firstWhere('id', $clinic);

        $this->assertContains('Clinic walkthrough', $titles);
        $this->assertContains('=Outstanding', $titles);
        $this->assertContains('Exam One', $titles);
        $this->assertNotContains('Another cohort', $titles, 'A cohort this learner is not registered on stays out.');
        $this->assertNotContains('Cancelled briefing', $titles, 'A cancelled class is not a date to keep.');
        $this->assertSame('Teaching', $row['kind']);
        $this->assertSame('DEMO-CSC101', $row['course']);
        $this->assertSame('Demo Lecturer', $row['owner'], 'The desk names the teacher who runs the class.');
        $this->assertSame(now()->addDays(3)->format('Y-m-d'), $row['date']);
        $this->assertSame('10:30', $row['time']);
        $this->assertSame($this->sortedDates($events), $events, 'The desk writes its dates in order.');
        $this->assertSame(['Deadline', 'Examination', 'Teaching'], $this->kinds($events));
    }

    public function test_institutional_dates_arrive_for_this_learners_courses_alone(): void
    {
        $ada = $this->loginAs('ada');
        $foreign = $this->courseOutsideHerRegistrations($ada);
        $recorded = $this->record('calendar_events', ['title' => 'Faculty clinic week', 'kind' => 'Teaching',
            'starts_at' => now()->addDays(9)->setTime(9, 0), 'reference' => 'DEMO-CSC102', 'recorded_by' => $ada->id]);
        $this->record('calendar_events', ['title' => 'Matriculation', 'kind' => 'Teaching',
            'starts_at' => now()->addDays(10)->setTime(9, 0)]);
        $this->record('calendar_events', ['title' => 'Another faculty', 'kind' => 'Deadline',
            'starts_at' => now()->addDays(11), 'reference' => $foreign]);
        $this->record('calendar_events', ['title' => 'Next year', 'kind' => 'Teaching', 'starts_at' => now()->addDays(200)]);

        $events = $this->data('/calendar')['events'];
        $titles = array_column($events, 'title');
        $row = collect($events)->firstWhere('id', $recorded);

        $this->assertContains('Faculty clinic week', $titles);
        $this->assertContains('Matriculation', $titles, 'A date that names no course belongs to the whole institution.');
        $this->assertNotContains('Another faculty', $titles, "A date recorded against $foreign stays off this desk.");
        $this->assertNotContains('Next year', $titles, 'The desk publishes a fixed horizon, not the whole calendar.');
        $this->assertSame('DEMO-CSC102', $row['course']);
        $this->assertSame('Ada Demo', $row['owner']);
        $this->assertSame('Institution', collect($events)->firstWhere('title', 'Matriculation')['course']);
    }

    public function test_an_accommodation_moves_the_examination_date_on_this_desk(): void
    {
        $ada = $this->loginAs('ada');
        $this->assessmentFixture($ada);
        $opens = now()->addDays(40)->setTime(14, 15);
        $exam = DB::table('examinations as ex')->join('assessment_items as i', 'i.id', '=', 'ex.item_id')
            ->where('i.title', 'Exam One')->value('ex.id');
        $this->record('accommodations', ['exam_id' => $exam, 'approved_by' => $ada->id,
            'enrolment_id' => $this->enrolmentId($ada, $this->offeringId('DEMO-CSC101-2026-1')),
            'overrides' => json_encode(['opens_at' => $opens])]);

        $row = collect($this->data('/calendar')['events'])->firstWhere('id', $exam);

        $this->assertSame('Examination', $row['kind']);
        $this->assertSame($opens->format('Y-m-d'), $row['date'], 'The learner reads the window they were granted.');
        $this->assertSame('14:15', $row['time']);
    }

    public function test_the_desk_names_the_term_and_its_boundaries_and_offers_no_editor(): void
    {
        $this->loginAs('ada');
        $desk = $this->data('/calendar');

        $this->assertSame(now()->format('Y-m-d'), $desk['today']);
        $this->assertSame('2026/2027 First Semester', $desk['term']);
        $this->assertSame([
            ['label' => '2026/2027 First Semester begins', 'date' => '1 Sep 2026', 'passed' => true],
            ['label' => '2026/2027 First Semester ends', 'date' => '31 Jan 2027', 'passed' => false],
        ], $desk['milestones']);
        $this->assertSame(
            [
                ['kind' => 'Teaching', 'tone' => 'sky'],
                ['kind' => 'Deadline', 'tone' => 'amber'],
                ['kind' => 'Examination', 'tone' => 'rose'],
                ['kind' => 'Booking', 'tone' => 'emerald'],
            ],
            $desk['kinds'],
        );
        $this->assertNull($desk['create_href'], 'Recording a date stays on the staff desk.');
        $this->assertNull($desk['reference_href']);
        $this->assertNull($desk['flash']);
    }

    public function test_a_learner_without_registrations_is_still_handed_the_desk(): void
    {
        $user = User::factory()->create();
        Student::factory()->for($user)->create();
        $this->actingAs($user)->withSession(['security.mfa_user' => $user->id]);

        $desk = $this->data('/calendar');

        $this->assertSame([], $desk['events']);
        $this->assertSame([], $desk['milestones']);
        $this->assertSame('Academic calendar', $desk['term']);
    }

    public function test_the_desk_belongs_to_a_learner_and_staff_keep_their_agenda(): void
    {
        $this->get('/calendar')->assertRedirect(route('login'));
        $teacher = $this->loginAs('lecturer');
        $agenda = $this->data('/calendar');

        $this->assertArrayHasKey('events', $agenda);
        $this->assertArrayNotHasKey('kinds', $agenda, 'A staff account keeps the agenda it has always been handed.');
        $this->assertTrue($teacher->lecturer()->exists());
    }

    public function test_a_withdrawal_takes_every_date_off_the_desk(): void
    {
        $ada = $this->loginAs('ada');
        $this->assessmentFixture($ada);
        $this->assertNotSame([], $this->data('/calendar')['events']);

        DB::table('enrolments')->where('student_id', $ada->student->id)->update(['status' => 'withdrawn']);
        $desk = $this->data('/calendar');

        $this->assertSame([], $desk['events'], 'A withdrawn registration leaves the learner no date to claim.');
        $this->assertSame([], $desk['milestones']);
    }

    /** A catalogue course this learner is not registered on, whatever else the demo campus gives them. */
    private function courseOutsideHerRegistrations(User $learner): string
    {
        $hers = DB::table('enrolments as e')
            ->join('offerings as o', 'o.id', '=', 'e.offering_id')
            ->join('curriculum_courses as cc', 'cc.id', '=', 'o.curriculum_course_id')
            ->join('courses as c', 'c.id', '=', 'cc.course_id')
            ->where('e.student_id', $learner->student->id)
            ->pluck('c.code')
            ->all();

        return (string) DB::table('courses')->whereNotIn('code', $hers)->value('code');
    }

    /** @param list<array<string, string>> $events @return list<array<string, string>> */
    private function sortedDates(array $events): array
    {
        usort($events, fn (array $a, array $b): int => ($a['date'].$a['time']) <=> ($b['date'].$b['time']));

        return $events;
    }

    /**
     * @param  list<array<string, string>>  $events
     * @return list<string>
     */
    private function kinds(array $events): array
    {
        return collect($events)->pluck('kind')->unique()->sort()->values()->all();
    }
}
