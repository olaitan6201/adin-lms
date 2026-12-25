<?php

namespace Tests\Support;

use Illuminate\Support\Facades\DB;

/**
 * A published result earned in a session the calendar has left behind, so a learner's record has a past
 * offering beside the current one. Needs InsightCase::record() over the seeded demo campus.
 */
trait ReleasesPastResult
{
    /** A published result earned in a session the calendar has left behind, worth two units. */
    private function releasePastSession(string $student, string $policy): void
    {
        $session = $this->record('academic_sessions', ['label' => '2024/25', 'starts_on' => '2024-09-01', 'ends_on' => '2025-07-31']);
        $term = $this->record('semesters', ['session_id' => $session, 'position' => 1,
            'starts_on' => '2024-09-01', 'ends_on' => '2025-01-31']);
        $course = $this->record('courses', ['department_id' => DB::table('departments')->where('code', 'DEMO-CS')->value('id'),
            'code' => 'DEMO-PAST']);
        $entry = $this->record('curriculum_courses', ['curriculum_id' => DB::table('curricula')->value('id'),
            'course_id' => $course, 'title' => 'Past course', 'description' => 'Fixture', 'credits' => '2',
            'level_id' => DB::table('academic_levels')->value('id'), 'semester_position' => 1, 'compulsory' => true]);
        $offering = $this->record('offerings', ['external_offering_id' => 'DEMO-PAST-2024-1',
            'curriculum_course_id' => $entry, 'semester_id' => $term, 'section' => 'A', 'status' => 'published',
            'delivery_mode' => 'blended', 'approved_by' => DB::table('users')->where('email', 'officer@demo.example.test')->value('id'),
            'approved_at' => now()]);
        $enrolment = $this->record('enrolments', ['student_id' => $student, 'offering_id' => $offering,
            'status' => 'registered', 'source_revision' => 1, 'enrolled_at' => now()]);
        $this->record('grades', ['policy_id' => $policy, 'enrolment_id' => $enrolment, 'revision' => 1,
            'total_percent' => 61, 'grade' => 'PASS', 'moderation_status' => 'approved',
            'approved_by' => DB::table('users')->where('email', 'officer@demo.example.test')->value('id'),
            'approved_at' => now()->subYear(), 'published_at' => now()->subYear()]);
    }
}
