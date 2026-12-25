<?php

namespace Tests\Feature\Insights;

use App\Enums\EnrolmentStatus;
use App\Models\AcademicSession;
use App\Models\Course;
use App\Models\Curriculum;
use App\Models\CurriculumCourse;
use App\Models\Department;
use App\Models\Enrolment;
use App\Models\Faculty;
use App\Models\Lecturer;
use App\Models\Offering;
use App\Models\Programme;
use App\Models\Semester;
use App\Models\Student;
use App\Models\TeachingAllocation;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * The demo campus widened until every departmental report figure rests on at least two source rows spread over
 * two departments, two faculties and three academic sessions, so each report clause (published, approved, an
 * active account, today inside the session, a released record) excludes a row as well as keeping rows. Using
 * this trait alone records the whole campus: see DepartmentalDelivery and DepartmentalAssessments.
 */
trait DepartmentalCampus
{
    use CampusHandles;
    use DepartmentalAssessments;
    use DepartmentalDelivery;

    /** @var array<string, string> ids keyed by handle, filled once by departmentalCampus() */
    private array $campus = [];

    /** @return array<string, string> every handle this extension recorded */
    private function departmentalCampus(): array
    {
        if ($this->campus !== []) {
            return $this->campus;
        }

        $this->campus = $this->addAcademicStructure();
        $this->staffTheCampus();
        $this->seatTheLearners();
        $this->departmentalDelivery();
        $this->departmentalAssessments();

        return $this->campus;
    }

    /**
     * DEMO-ENG/DEMO-EE holds a published offering in a second running session, a second offering still
     * awaiting approval, and a published offering of DEMO-CS in a session the calendar has closed.
     *
     * @return array<string, string>
     */
    private function addAcademicStructure(): array
    {
        $officer = $this->demoUser('officer');
        $lecturer = $this->demoUser('lecturer');
        $computing = (string) DB::table('departments')->where('code', 'DEMO-CS')->value('id');
        $undergraduate = (string) DB::table('curricula')->value('id');
        $level = (string) DB::table('academic_levels')->value('id');
        $engineering = Faculty::factory()->create(['code' => 'DEMO-ENG', 'name' => 'Engineering']);
        $electrical = Department::factory()->create([
            'faculty_id' => $engineering->id, 'code' => 'DEMO-EE', 'name' => 'Electrical Engineering',
        ]);
        $programme = Programme::factory()->create([
            'department_id' => $electrical->id, 'code' => 'DEMO-BEE', 'name' => 'BEng Electrical',
        ]);
        $curriculum = Curriculum::factory()->create([
            'programme_id' => $programme->id, 'version' => 1, 'status' => 'approved',
            'approved_by' => $officer, 'approved_at' => now(),
        ]);
        $running = $this->openSession('DEMO 2027/2028', now()->subMonthsNoOverflow(2), now()->addMonthsNoOverflow(8));
        $closed = $this->openSession('DEMO 2024/2025', now()->subMonthsNoOverflow(20), now()->subMonthsNoOverflow(8));
        $secondTerm = $this->openTerm($running);
        $lastTerm = $this->openTerm($closed);

        return [
            'officer' => $officer, 'lecturer' => $lecturer, 'level' => $level,
            'faculty' => (string) $engineering->id, 'cs' => $computing, 'ee' => (string) $electrical->id,
            'curriculum' => (string) $curriculum->id,
            'running' => (string) $running->id, 'closed' => (string) $closed->id,
            'termRunning' => $secondTerm, 'termClosed' => $lastTerm,
            'live' => $this->offer('DEMO-EE201-2027-1', $this->catalogue($curriculum->id, $electrical->id, 'DEMO-EE201', 'Electrical Systems', 1, $level), $secondTerm, $officer),
            'draft' => $this->offer('DEMO-EE202-2027-1', $this->catalogue($curriculum->id, $electrical->id, 'DEMO-EE202', 'Signals and Networks', 2, $level), $secondTerm, $officer, awaiting: true),
            'archive' => $this->offer('DEMO-CSC103-2024-1', $this->catalogue($undergraduate, $computing, 'DEMO-CSC103', 'Discrete Mathematics', 2, $level), $lastTerm, $officer),
            'cs101' => $this->offeringId('DEMO-CSC101-2026-1'),
        ];
    }

    private function openSession(string $label, $starts, $ends): AcademicSession
    {
        return AcademicSession::factory()->create([
            'label' => $label, 'starts_on' => $starts->toDateString(), 'ends_on' => $ends->toDateString(),
        ]);
    }

    /** The first semester of the session, spanning the dates the report filters the session on. */
    private function openTerm(AcademicSession $session): string
    {
        return (string) Semester::factory()->create([
            'session_id' => $session->id, 'position' => 1,
            'starts_on' => $session->starts_on, 'ends_on' => $session->ends_on,
        ])->id;
    }

    /** A course of this department carried on that curriculum, so the rollup finds its department. */
    private function catalogue($curriculum, $department, string $code, string $title, int $position, string $level): string
    {
        $course = Course::factory()->create(['department_id' => $department, 'code' => $code]);

        return (string) CurriculumCourse::factory()->create([
            'curriculum_id' => $curriculum, 'course_id' => $course->id, 'title' => $title,
            'description' => "Departmental fixture for $code.", 'credits' => '3.0', 'level_id' => $level,
            'semester_position' => $position, 'compulsory' => true,
        ])->id;
    }

    private function offer(string $external, string $entry, string $term, string $officer, bool $awaiting = false): string
    {
        return (string) Offering::factory()->create([
            'external_offering_id' => $external, 'curriculum_course_id' => $entry, 'semester_id' => $term,
            'section' => 'A', 'delivery_mode' => 'blended', 'status' => $awaiting ? 'draft' : 'published',
            'approved_by' => $awaiting ? null : $officer, 'approved_at' => $awaiting ? null : now(),
        ])->id;
    }

    /** Two lecturers of the new department: one holds every new offering, one is off the roll. */
    private function staffTheCampus(): void
    {
        $held = $this->hire('eelect', 'Dr Emeka Engineering', 'DEMO-L2', $this->campus['ee']);
        $offroll = $this->hire('offroll', 'Dr Rita Retired', 'DEMO-L3', $this->campus['ee'], 'suspended');
        $this->campus['eelect'] = $held;
        $this->campus['offroll'] = $offroll;
        $this->campus['l1'] = (string) DB::table('lecturers')->where('staff_number', 'DEMO-L1')->value('id');
        foreach (['live', 'draft', 'archive'] as $handle) {
            TeachingAllocation::factory()->create(['lecturer_id' => $held, 'offering_id' => $this->campus[$handle]]);
        }

        TeachingAllocation::factory()->create(['lecturer_id' => $offroll, 'offering_id' => $this->campus['live']]);
        TeachingAllocation::factory()->create([
            'lecturer_id' => $this->campus['l1'], 'offering_id' => $this->campus['archive'],
        ]);
    }

    private function hire(string $handle, string $name, string $staff, $department, string $status = 'active'): string
    {
        $user = User::factory()->create([
            'email' => "$handle@demo.example.test", 'full_name' => $name, 'status' => $status,
        ]);
        $this->campus["user-$handle"] = (string) $user->id;

        return (string) Lecturer::factory()->create([
            'user_id' => $user->id, 'staff_number' => $staff, 'department_id' => $department,
        ])->id;
    }

    /** Seats the three learners across the new offerings in every state the reports tell apart. */
    private function seatTheLearners(): void
    {
        $this->campus['ada'] = $this->learnerId('DEMO-ADA');
        $this->campus['tunde'] = $this->learnerId('DEMO-TUNDE');
        $this->campus['femi'] = (string) Student::factory()->create([
            'external_student_id' => 'DEMO-FEMI', 'matric_number' => 'DEMO/26/FEMI',
        ])->id;

        $this->seat($this->campus['ada'], 'live');
        $this->seat($this->campus['femi'], 'live');
        $this->seat($this->campus['femi'], 'draft');
        $this->seat($this->campus['ada'], 'draft');
        $this->seat($this->campus['tunde'], 'live', status: EnrolmentStatus::Withdrawn);
        $this->seat($this->campus['ada'], 'archive', finished: true);
        $this->seat($this->campus['femi'], 'archive', finished: true);
    }

    private function seat(string $student, string $handle, EnrolmentStatus $status = EnrolmentStatus::Registered, bool $finished = false): string
    {
        return (string) Enrolment::factory()->create([
            'student_id' => $student, 'offering_id' => $this->campus[$handle], 'status' => $status,
            'source_revision' => $status === EnrolmentStatus::Withdrawn ? 2 : 1,
            'completed_at' => $finished ? now()->subWeek() : null,
        ])->id;
    }
}
