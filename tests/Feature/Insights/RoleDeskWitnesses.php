<?php

namespace Tests\Feature\Insights;

use App\Enums\Assessment\ModerationStatus;
use App\Enums\EnrolmentStatus;
use App\Models\Lecturer;
use App\Models\Student;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * The handful of rows the shared campus is missing for the two role desks to be a witness rather than a formality.
 *
 * DepartmentalCampus leaves the lecturer with nothing awaiting a mark, one weekly release bucket, no class
 * that ended without a recording and no finished seat — so a card that counts nothing would agree with a card
 * that counts the rows. Each planting here makes one card figure non-zero *and* unequal to its neighbour, and
 * the two idle accounts and the seat withdrawal are the mutations both criteria need.
 */
trait RoleDeskWitnesses
{
    use CampusHandles;

    /**
     * Two filings on the live offering's unclaimed assignment, neither marked: one filed six hours ago and one
     * two days ago, so the queue count and the "arrived in the last 24 hours" clause cannot agree by accident.
     */
    private function fileUnmarkedWork(): void
    {
        $this->fileOn('live', 'Open task, nothing filed', 'ada', 6);
        $this->fileOn('live', 'Open task, nothing filed', 'femi', 50);
    }

    /** Releases the result the draft offering still holds back, two weeks before the other release. */
    private function releaseAnEarlierResult(): void
    {
        $grade = DB::table('grades as g')
            ->join('enrolments as e', 'e.id', '=', 'g.enrolment_id')
            ->where('e.offering_id', $this->campus('draft'))
            ->where('g.moderation_status', 'pending')
            ->value('g.id');
        $this->assertNotNull($grade, 'The draft offering holds no withheld result to release.');
        $released = now()->subWeeks(2);

        DB::table('grades')->where('id', $grade)->update([
            'moderation_status' => 'approved', 'approved_by' => $this->campus('officer'),
            'approved_at' => $released, 'published_at' => $released,
        ]);
    }

    /** A class still marked scheduled a week past its hour, which had no recording saved against it. */
    private function missAClassWithoutRecording(): void
    {
        $this->record('classes', [
            'offering_id' => $this->campus('draft'), 'title' => 'Missed clinic', 'status' => 'scheduled',
            'starts_at' => now()->subDays(8), 'ends_at' => now()->subDays(8)->addHour(),
        ]);
    }

    /**
     * A class that ended with its recording already saved, which is the other half of the publish figure: only
     * a session nobody recorded is owed a publish.
     */
    private function publishAClassRecording(): void
    {
        $lesson = DB::table('modules')->where('offering_id', $this->campus('draft'))
            ->where('kind', 'not like', 'draft:%')->orderBy('position')->value('id');
        $this->assertNotNull($lesson, 'The draft offering has no published lesson to hold a recording.');
        $material = $this->record('learning_materials', [
            'module_id' => $lesson, 'title' => 'Recorded clinic', 'download_allowed' => true,
        ]);

        $this->record('classes', [
            'offering_id' => $this->campus('draft'), 'title' => 'Recorded clinic', 'status' => 'scheduled',
            'starts_at' => now()->subDays(6), 'ends_at' => now()->subDays(6)->addHour(),
            'recording_material_id' => $material,
        ]);
    }

    /**
     * The office recalls a released result for correction. Its publication timestamps stay where they are, so
     * only the moderation state says the result is no longer out — a desk that reads publication alone keeps
     * averaging a result the institution has withdrawn from view.
     */
    private function recallAReleasedResult(string $learner, string $handle): void
    {
        $recalled = DB::table('grades as g')->join('enrolments as e', 'e.id', '=', 'g.enrolment_id')
            ->where('e.offering_id', $this->campus($handle))
            ->where('e.student_id', $this->campus($learner))
            ->whereNotNull('g.published_at')
            ->update(['moderation_status' => ModerationStatus::CorrectionRequested->value]);

        $this->assertSame(1, $recalled, 'The campus holds no released result of '.$learner.' on '.$handle.' to recall.');
    }

    /**
     * One more held session on DEMO-CSC101 alone, which the learner missed. Without it every course of the
     * campus has the same attendance pattern, so the landing's roll-up would agree with any single course's own
     * meter by coincidence rather than by arithmetic.
     */
    private function oweALearnerAnAbsence(): void
    {
        $class = $this->record('classes', [
            'offering_id' => $this->campus('cs101'), 'title' => 'Extra clinic', 'status' => 'held',
            'starts_at' => now()->subDays(9), 'ends_at' => now()->subDays(9)->addHour(),
        ]);

        $this->record('attendance', [
            'class_id' => $class, 'user_id' => $this->learnerUser('ada'), 'status' => 'absent',
            'method' => 'manual', 'recorded_by' => $this->campus('lecturer'), 'recorded_at' => now()->subDays(9),
        ]);
    }

    /** The institution withdraws this learner's seat, leaving the record and the marks where they are. */
    private function withdrawSeat(string $learner, string $handle): void
    {
        $withdrawn = DB::table('enrolments')
            ->where('student_id', $this->campus($learner))
            ->where('offering_id', $this->campus($handle))
            ->update(['status' => EnrolmentStatus::Withdrawn->value, 'source_revision' => 2]);

        $this->assertSame(1, $withdrawn, 'The campus holds no seat of '.$learner.' on '.$handle.' to withdraw.');
    }

    /** A lecturer of the department whom no offering holds and no scope grants. @return string the login */
    private function hireAnIdleLecturer(): string
    {
        $user = User::factory()->create([
            'email' => 'novice@demo.example.test', 'full_name' => 'Dr Nadia Newcomer',
        ]);
        Lecturer::factory()->create([
            'user_id' => $user->id, 'staff_number' => 'DEMO-L9', 'department_id' => $this->campus('ee'),
        ]);

        return 'novice';
    }

    /** A learner on the register of nothing at all. @return string the login */
    private function enrolAnIdleLearner(): string
    {
        $user = User::factory()->create([
            'email' => 'ghost@demo.example.test', 'full_name' => 'Greta Ghost',
        ]);
        Student::factory()->create([
            'user_id' => $user->id, 'external_student_id' => 'DEMO-GHOST', 'matric_number' => 'DEMO/26/GHOST',
        ]);

        return 'ghost';
    }

    private function fileOn(string $handle, string $title, string $learner, int $hoursAgo): void
    {
        $offering = $this->campus($handle);
        $assignment = DB::table('assignments as a')
            ->join('assessment_items as i', 'i.id', '=', 'a.item_id')
            ->join('gradebooks as g', 'g.id', '=', 'i.gradebook_id')
            ->where('g.offering_id', $offering)->where('i.title', $title)->value('a.id');
        $seat = DB::table('enrolments')->where('offering_id', $offering)
            ->where('student_id', $this->campus($learner))->value('id');
        $this->assertNotNull($assignment);
        $this->assertNotNull($seat);
        $submission = $this->record('submissions', ['assignment_id' => $assignment, 'enrolment_id' => $seat]);

        $version = $this->record('submission_versions', [
            'submission_id' => $submission, 'revision' => 1, 'receipt' => 'DEMO-'.Str::upper(Str::random(8)),
            'submitted_at' => now()->subHours($hoursAgo), 'submitted_by' => $this->seatOwner((string) $seat),
            'body' => 'Draft of the workbook.',
        ]);

        $this->record('submission_recipients', ['version_id' => $version, 'enrolment_id' => $seat]);
    }

    private function seatOwner(string $seat): string
    {
        return (string) DB::table('enrolments as e')
            ->join('students as s', 's.id', '=', 'e.student_id')->where('e.id', $seat)->value('s.user_id');
    }
}
