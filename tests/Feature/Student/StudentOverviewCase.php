<?php

namespace Tests\Feature\Student;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Insights\InsightCase;

/**
 * Shared demo-campus fixture for the student desk: one published CSC101/CSC102 pair per learner.
 */
abstract class StudentOverviewCase extends InsightCase
{
    protected const NOON = '2026-11-26 12:00:00';

    protected const KEYS = ['greeting', 'description', 'resume', 'downloadsHref', 'tiles', 'study', 'upcoming',
        'upcomingSubtitle', 'upcomingHorizon', 'courses', 'coursesSubtitle', 'coursesHref', 'pending',
        'pendingCount', 'results', 'notices'];

    protected const TILE_KEYS = ['id', 'label', 'value', 'change', 'changeTone', 'changeLabel', 'icon'];

    protected const TILES = ['courses', 'lessons', 'pending', 'attendance'];

    /** @return array<string, mixed> */
    protected function overview(): array
    {
        return $this->data('/student/overview')['overview'];
    }

    protected function enrolmentId(User $learner, string $offeringId): string
    {
        return DB::table('enrolments')->where('student_id', $learner->student->id)
            ->where('offering_id', $offeringId)->value('id');
    }

    protected function assignmentId(string $title): string
    {
        return DB::table('assignments as a')->join('assessment_items as i', 'i.id', '=', 'a.item_id')
            ->where('i.title', $title)->value('a.id');
    }

    protected function offeringId(string $externalId): string
    {
        return DB::table('offerings')->where('external_offering_id', $externalId)->value('id');
    }

    protected function takeLesson(User $learner, string $offeringId): void
    {
        $this->record('lesson_progress', ['enrolment_id' => $this->enrolmentId($learner, $offeringId),
            'module_id' => DB::table('modules')->where('offering_id', $offeringId)->orderBy('position')->value('id'),
            'last_seen' => now(), 'completed_at' => now()]);
    }

    /** One present and one absent mark in the learner's own running semester. */
    protected function markAttendance(User $learner, string $offeringId): void
    {
        $teacher = User::where('email', 'lecturer@demo.example.test')->value('id');

        foreach (['present', 'absent'] as $step => $status) {
            $class = $this->record('classes', ['offering_id' => $offeringId, 'title' => 'Past lecture '.$step,
                'status' => 'held', 'starts_at' => now()->subDays($step + 2), 'ends_at' => now()->subDays($step + 1)]);
            $this->record('attendance', ['class_id' => $class, 'user_id' => $learner->id, 'status' => $status,
                'method' => 'manual', 'recorded_by' => $teacher, 'recorded_at' => now()]);
        }
    }
}
