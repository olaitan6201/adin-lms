<?php

namespace App\Services\Lecturer;

use App\Models\LessonProgress;
use App\Models\Offering;

/**
 * Health, attention items, offering facts and the roster summary for one offering.
 */
final class WorkspaceOverview
{
    public function __construct(
        private readonly LecturerOverviewMarking $marking,
        private readonly WorkspaceAttendance $attendance,
        private readonly WorkspaceRoster $roster,
    ) {}

    /**
     * @param  list<array<string, mixed>>  $modules
     * @param  list<array<string, mixed>>  $resources
     * @param  list<array<string, mixed>>  $assignments
     * @return array<string, mixed>
     */
    public function build(Offering $offering, int $learners, array $modules, array $resources, array $assignments, ?float $attendance): array
    {
        $published = count(array_filter($modules, fn (array $module): bool => $module['published']));
        $awaiting = $this->marking->awaitingCount([$offering->id]);

        return [
            'tiles' => [
                ['label' => 'Enrolled students', 'value' => (string) $learners],
                ['label' => 'Published modules', 'value' => $published.' of '.count($modules)],
                ['label' => 'Resources', 'value' => (string) count($resources)],
                ['label' => 'Assignments', 'value' => (string) count($assignments)],
            ],
            'progress' => $this->progress($offering, $learners, count($modules), $assignments, $attendance),
            'attention' => $this->attention($offering, $modules, $awaiting),
            'details' => $this->roster->details($offering, $learners),
            'students' => $this->roster->students($offering, count($modules)),
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $assignments
     * @return list<array<string, mixed>>
     */
    private function progress(Offering $offering, int $learners, int $modules, array $assignments, ?float $attendance): array
    {
        $completed = LessonProgress::query()
            ->join('modules', 'modules.id', '=', 'lesson_progress.module_id')
            ->where('modules.offering_id', $offering->id)
            ->whereNotNull('lesson_progress.completed_at')
            ->count();
        $submitted = (int) array_sum(array_column($assignments, 'submitted'));

        return [
            [
                'label' => 'Material completed by students',
                'value' => $learners && $modules ? (int) round(100 * $completed / ($learners * $modules)) : null,
            ],
            [
                'label' => 'Assignment submission rate',
                'value' => $learners && $assignments ? (int) round(100 * $submitted / ($learners * count($assignments))) : null,
            ],
            ['label' => 'Attendance', 'value' => $attendance],
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $modules
     * @return list<array<string, mixed>>
     */
    private function attention(Offering $offering, array $modules, int $awaiting): array
    {
        $drafts = count(array_filter($modules, fn (array $module): bool => ! $module['published']));
        $below = $this->attendance->below($offering, 60);
        $items = [];

        if ($drafts > 0) {
            $items[] = [
                'icon' => 'alert',
                'tone' => 'amber',
                'title' => $drafts.' '.($drafts === 1 ? 'module is' : 'modules are').' still in draft',
                'meta' => 'Draft modules stay invisible to students until they are published.',
                'tab' => 'content',
            ];
        }

        if ($awaiting > 0) {
            $items[] = [
                'icon' => 'clipboard',
                'tone' => 'amber',
                'title' => $awaiting.' '.($awaiting === 1 ? 'submission is' : 'submissions are').' waiting for a score',
                'meta' => 'Open the assignment to mark the queue.',
                'href' => route('lecturer.courses.assignments.index', $offering, false),
            ];
        }

        if ($below > 0) {
            $items[] = [
                'icon' => 'users',
                'tone' => 'rose',
                'title' => $below.' '.($below === 1 ? 'student is' : 'students are').' below 60% attendance',
                'meta' => 'Counted across the held sessions of this course.',
                'href' => route('lecturer.attendance.show', $offering, false),
            ];
        }

        return $items;
    }
}
