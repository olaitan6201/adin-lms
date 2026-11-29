<?php

namespace Tests\Support;

use App\Models\AcademicPathway;
use App\Models\Course;
use App\Models\CourseOutcome;
use App\Models\CourseRevision;
use App\Models\CurriculumCourse;
use App\Models\LearningMaterial;
use App\Models\Module;
use App\Models\OutcomeMapping;
use App\Models\Prerequisite;
use App\Models\ProgrammeLevel;
use App\Models\ProgrammeOutcome;
use App\Models\Semester;
use App\Models\User;

/**
 * The catalogue record the admin course desk reads: one listing with its revision,
 * outcome mapping, prerequisite and delivery rows. Use inside a class that extends
 * Tests\Feature\Assessment\AssessmentCase, which supplies the taught offering and actors.
 */
trait BuildsCourseRecord
{
    protected Course $prerequisite;

    protected function record(): CurriculumCourse
    {
        $listing = $this->offering->curriculumCourse;
        $pathway = AcademicPathway::factory()->create();
        $listing->curriculum->forceFill([
            'academic_pathway_id' => $pathway->id,
            'academic_programme_id' => $pathway->academic_programme_id,
        ])->save();
        $revision = CourseRevision::factory()->create(['course_id' => $listing->course_id]);
        $programmeLevel = ProgrammeLevel::factory()->create(['academic_programme_id' => $pathway->academic_programme_id]);
        $listing->forceFill([
            'title' => 'Financial Accounting III',
            'description' => 'Group reporting from ledger to consolidated statements.',
            'outline' => 'Foreign currency, then consolidation.',
            'credits' => '3.5',
            'semester_position' => 2,
            'course_revision_id' => $revision->id,
            'academic_programme_id' => $pathway->academic_programme_id,
            'programme_level_id' => $programmeLevel->id,
            'category' => 'core',
            'requirement_mode' => 'individual',
        ])->save();
        $outcome = CourseOutcome::forceCreate(['curriculum_course_id' => $listing->id, 'statement' => 'Consolidate a group.']);
        $programme = ProgrammeOutcome::forceCreate([
            'curriculum_id' => $listing->curriculum_id,
            'statement' => 'Communicate technical findings.',
        ]);
        OutcomeMapping::forceCreate(['course_outcome_id' => $outcome->id, 'programme_outcome_id' => $programme->id]);
        $this->prerequisite = $this->listedCourse('Financial Accounting I');
        Prerequisite::forceCreate(['curriculum_course_id' => $listing->id, 'required_course_id' => $this->prerequisite->id]);
        $this->offering->forceFill([
            'semester_id' => Semester::factory()->create(['position' => 2])->id,
            'delivery_mode' => 'blended',
            'section' => 'A1',
        ])->save();
        $lesson = Module::factory()->create([
            'offering_id' => $this->offering->id,
            'position' => 1,
            'kind' => 'chapter',
            'title' => 'Ledgers',
        ]);
        Module::factory()->create([
            'offering_id' => $this->offering->id,
            'position' => 2,
            'kind' => 'draft:weekly',
            'title' => 'Consolidation',
        ]);
        LearningMaterial::factory()->create(['module_id' => $lesson->id, 'title' => 'Consolidation reader']);

        return $listing;
    }

    protected function listedCourse(string $title): Course
    {
        $course = Course::factory()->create();
        CurriculumCourse::factory()->create(['course_id' => $course->id, 'title' => $title]);

        return $course;
    }

    protected function administrator(): User
    {
        $user = User::factory()->create();
        $this->artisan('authority:grant', [
            'user' => $user->id,
            'role' => 'institutional_admin',
            'scope' => 'institution',
        ])->assertSuccessful();

        return $user;
    }
}
