<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Tables that never recorded write instants, grouped by surface.
     *
     * @var array<string, list<string>>
     */
    private const TABLES = [
        'institution' => [
            'academic_levels',
            'academic_sessions',
            'departments',
            'faculties',
            'semesters',
            'programmes',
            'modules',
            'system_configuration',
        ],
        'people' => [
            'lecturers',
            'student_photos',
            'credentials',
            'guardian_access',
            'privacy_consents',
            'accommodations',
        ],
        'curriculum' => [
            'prerequisites',
            'outcome_mappings',
            'course_outcomes',
            'programme_outcomes',
            'curriculum_adoption_decisions',
        ],
        'learning' => [
            'attendance',
            'classes',
            'learning_materials',
            'lesson_progress',
            'study_groups',
            'group_members',
            'teaching_allocations',
            'teaching_plans',
            'files',
        ],
        'assessment' => [
            'assessment_items',
            'assessment_scores',
            'assessment_criterion_feedback',
            'attempt_questions',
            'examination_attempts',
            'examination_responses',
            'examinations',
            'exam_slots',
            'question_banks',
            'questions',
            'question_versions',
            'gradebooks',
            'gradebook_publications',
            'grade_inputs',
            'grades',
            'grade_boundaries',
            'grading_policy_items',
            'placement_acceptances',
        ],
        'coursework' => [
            'assignments',
            'assignment_references',
            'submissions',
            'submission_files',
            'submission_recipients',
            'submission_versions',
        ],
        'community' => [
            'announcements',
            'forums',
            'posts',
            'private_messages',
            'notification_deliveries',
        ],
        'governance' => [
            'access_scopes',
            'auth_sessions',
            'student_sessions',
            'login_events',
            'audit_logs',
            'permissions',
            'roles',
            'role_grants',
            'role_permissions',
            'privacy_approval_receipts',
        ],
    ];

    public function up(): void
    {
        foreach (self::TABLES as $names) {
            foreach ($names as $name) {
                Schema::table($name, function (Blueprint $table): void {
                    $table->timestampsTz();
                });
            }
        }
    }

    public function down(): void
    {
        throw new LogicException('Domain write instants are forward-only; use a reviewed forward fix or restore.');
    }
};
