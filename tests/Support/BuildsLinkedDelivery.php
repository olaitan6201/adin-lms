<?php

namespace Tests\Support;

use App\Models\CurriculumCourse;
use App\Models\Offering;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * One course, fully linked the way an installation links it: the institutional feed, then the doors.
 *
 * Composed on top of `BuildsPortalCatalogue` and `BuildsPortalDelivery`, which put the rows in the view. The
 * point is that nothing here hand-places a row the register owns: the plan is approved through the academic
 * decision doors, the lecturer is hired through the staff register against the portal's own staff code and
 * allocated through the delivery desk (which is what writes `teaching_allocations` beside the offering-scoped
 * lecturer grant), the section is prepared through the delivery door, and the learner is bound by
 * `roster:link` — the only thing that ever sets `students.user_id`, since the identity pass refuses to decide
 * a match on the feed's word. A status predicate that only one surface carries is then visible.
 */
trait BuildsLinkedDelivery
{
    protected const LINKED_OFFERING = 'CSC101-2026-2027-1';

    /**
     * The published offering with its bound learner and its allocated lecturer. The signed-in actor stays the
     * officer the caller granted, so a lifecycle door can follow immediately.
     *
     * @return array{Offering, User, User}
     */
    protected function linkedDelivery(): array
    {
        // The teaching term has to contain today, or the lecturer's own list filters the course out of it.
        $this->travelTo('2026-11-26 12:00:00');
        $this->publishApprovedDelivery();
        $this->describeUnits();
        $this->publishDelivery();
        $offering = Offering::where('external_offering_id', self::LINKED_OFFERING)->sole();
        $entry = CurriculumCourse::where('course_id', $this->course('CSC101'))->sole();
        $this->approveLinkedPlan($entry);
        $teacher = $this->hireLinkedLecturer();
        $this->post(route('admin.delivery.allocations', $offering), [
            'lead_lecturer_id' => DB::table('lecturers')->where('staff_number', 'STF-00001')->value('id'),
        ])->assertSessionHasNoErrors();
        $this->post("/admin/delivery/$offering->id/prepare", [
            'curriculum_course_id' => $entry->id,
            'semester_id' => $offering->semester_id,
            'section' => $offering->section,
            'delivery_mode' => $offering->delivery_mode,
        ])->assertSessionHasNoErrors();
        $this->post("/admin/delivery/$offering->id/publish")->assertSessionHasNoErrors();

        return [$offering, $this->admitLinkedLearner(), $teacher];
    }

    /**
     * The definition and the plan an offering is published against, walked through the decision doors in the
     * order the register demands: every revision first, then the pathway that places it.
     */
    private function approveLinkedPlan(CurriculumCourse $entry): void
    {
        foreach (CurriculumCourse::where('curriculum_id', $entry->curriculum_id)->get() as $assigned) {
            $path = "/admin/academic-core/course-revisions/$assigned->course_revision_id";
            $this->post("$path/review", ['status' => 'draft'])->assertSessionHasNoErrors();
            $this->post("$path/approve", ['status' => 'reviewed'])->assertSessionHasNoErrors();
        }

        $plan = "/admin/academic-core/curriculum/$entry->curriculum_id";
        $this->post("$plan/review", ['status' => 'draft'])->assertSessionHasNoErrors();
        $this->post("$plan/approve", ['status' => 'reviewed'])->assertSessionHasNoErrors();
    }

    /** Registered against `STF-00001`, the code the feed published for the staff member who teaches the unit. */
    private function hireLinkedLecturer(): User
    {
        $account = User::factory()->create();
        $this->post('/staff', [
            'staff_number' => 'STF-00001',
            'user_id' => $account->id,
            'department_id' => DB::table('departments')->where('code', 'CSC')->value('id'),
            'verified' => true,
        ])->assertSessionHasNoErrors();

        return $account;
    }

    private function admitLinkedLearner(): User
    {
        $account = User::factory()->create();
        $this->artisan('roster:link', ['student' => 'STU-000001', 'user' => $account->id])->assertSuccessful();

        return $account;
    }
}
