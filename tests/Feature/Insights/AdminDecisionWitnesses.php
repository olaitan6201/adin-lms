<?php

namespace Tests\Feature\Insights;

use App\Models\Lecturer;
use App\Models\Semester;
use App\Models\TeachingAllocation;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * The rows the administration landing's decision cards have to tell apart: a question re-saved under another kind,
 * a paper that opens later, an audit entry that answers for who asked, and the trail entry that is too old to be
 * called recent. A second faculty's class arrives here too, because one faculty has no average to trail. Nothing here reads a card — the test states which witness it needs and lets the oracle recount it.
 */
trait AdminDecisionWitnesses
{
    /** Writes one audit trail entry, and returns its identifier. */
    private function log(string $actor, string $action, string $subject, Carbon $at, ?string $message = null): string
    {
        return $this->record('audit_logs', [
            'actor_id' => $actor, 'action' => $action, 'subject_key' => $subject, 'occurred_at' => $at,
            'details' => $message === null ? null : json_encode(['message' => $message]),
        ]);
    }

    /** Records who asked for a queued decision, and when. */
    private function seedTrail(string $grade, string $actor, Carbon $at): void
    {
        $this->log($actor, 'grade.calculated', "grades:$grade", $at);
    }

    /** One bank on a course, with the first question re-saved under a different kind. */
    private function plantBank(string $course, string $marker, array $kinds): void
    {
        $bank = $this->record('question_banks', ['course_id' => $course, 'topic' => "Bank $marker"]);

        foreach ($kinds as $index => $kind) {
            $question = $this->record('questions', ['bank_id' => $bank]);
            $this->version($question, 1, $kind);

            if ($index === 0) {
                $this->version($question, 2, 'mcq');
            }
        }
    }

    /** A revision of a bank question, carrying the marking key the cards must never print. */
    private function version(string $question, int $revision, string $kind): void
    {
        $this->record('question_versions', [
            'question_id' => $question, 'revision' => $revision, 'kind' => $kind,
            'prompt' => 'Private prompt', 'marking_key' => '{"answer":"private-key"}',
        ]);
    }

    /** A second paper on a class that already has a gradebook, opened at the moment the caller places it. */
    private function openPaper(string $offering, string $title, Carbon $opens, Carbon $closes): void
    {
        $this->record('examinations', [
            'item_id' => $this->record('assessment_items', [
                'gradebook_id' => $this->gradebookOf($offering),
                'title' => $title, 'kind' => 'exam', 'weight_percent' => 30, 'maximum_score' => 100,
            ]),
            'opens_at' => $opens, 'closes_at' => $closes, 'duration_seconds' => 5400, 'max_attempts' => 1, 'shuffle_options' => false,
        ]);
    }

    private function gradebookOf(string $offering): string
    {
        return (string) DB::table('gradebooks')->where('offering_id', $offering)->value('id');
    }

    /** The faculty DEMO-CS belongs to, which is where the second faculty of the session is taught. */
    private function scienceName(): string
    {
        return (string) DB::table('faculties')->where('code', 'DEMO-SCI')->value('name');
    }

    /** Hires a lecturer whose only class of the session is the offering still awaiting approval. */
    private function unapprovedLecturer(string $offering, string $department): string
    {
        $lecturer = Lecturer::factory()->create([
            'user_id' => User::factory()->create(['email' => 'waiting@demo.example.test', 'full_name' => 'Dr Wole Waiting'])->id,
            'staff_number' => 'DEMO-L9', 'department_id' => $department,
        ]);
        TeachingAllocation::factory()->create(['lecturer_id' => $lecturer->id, 'offering_id' => $offering]);

        return (string) $lecturer->id;
    }

    /** A semester of its own, so the session holds a second faculty's class. */
    private function extraTerm(string $session): string
    {
        $dates = DB::table('academic_sessions')->where('id', $session)->first(['starts_on', 'ends_on']);

        return (string) Semester::factory()->create([
            'session_id' => $session, 'position' => 9, 'starts_on' => $dates->starts_on, 'ends_on' => $dates->ends_on,
        ])->id;
    }

    /** Marks a seat as having finished one lesson of the offering. */
    private function finish(string $seat, string $lesson): void
    {
        $this->record('lesson_progress', [
            'enrolment_id' => $seat, 'module_id' => $lesson,
            'last_seen' => now('UTC')->subHour(), 'completed_at' => now('UTC')->subHour(),
        ]);
    }

    private function courseOf(string $offering): string
    {
        return (string) DB::table('offerings as o')->join('curriculum_courses as cc', 'cc.id', '=', 'o.curriculum_course_id')
            ->where('o.id', $offering)->value('cc.course_id');
    }
}
