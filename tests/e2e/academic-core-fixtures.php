<?php

use App\Enums\CurriculumStatus;
use App\Models\AcademicPathway;
use App\Models\AcademicProgramme;
use App\Models\Course;
use App\Models\CourseRevision;
use App\Models\Curriculum;
use App\Models\CurriculumCourse;
use App\Models\Department;
use App\Models\Programme;
use App\Models\ProgrammeLevel;
use App\Models\Specialization;
use App\Models\User;

function seedAcademicCoreFixture(string $run, string $suffix): void
{
    $department = Department::query()->orderBy('name')->orderBy('code')->firstOrFail();
    $programme = AcademicProgramme::query()->firstOrCreate(
        ['code' => "CORE-{$suffix}"],
        ['name' => "Core test programme {$suffix}"],
    );
    $specialization = Specialization::query()->firstOrCreate(
        ['department_id' => $department->id, 'code' => "TRACK-{$suffix}"],
        ['name' => "Core test specialization {$suffix}"],
    );
    $pathway = AcademicPathway::query()->firstOrCreate([
        'specialization_id' => $specialization->id,
        'academic_programme_id' => $programme->id,
    ]);
    $level = ProgrammeLevel::query()->firstOrCreate(
        ['academic_programme_id' => $programme->id, 'code' => '100'],
        ['label' => "Core test level {$suffix}", 'position' => 1],
    );

    $approver = User::query()->where('email', "academic-core-{$suffix}@demo.example.test")->sole();
    $assignedCourse = Course::unguarded(fn (): Course => Course::firstOrCreate(
        ['code' => "QA-REV-{$suffix}"],
        ['department_id' => $department->id],
    ));
    $revisionTitle = "Confirmed course revision {$suffix}";
    $revision = CourseRevision::unguarded(fn (): CourseRevision => CourseRevision::firstOrCreate(
        ['course_id' => $assignedCourse->id, 'revision_number' => 1],
        [
            'title' => $revisionTitle,
            'description' => 'Course catalogue content.',
            'standard_units' => '3.25000000',
            'status' => CurriculumStatus::Approved,
            'approved_by' => $approver->id,
            'approved_at' => now(),
        ],
    ));

    // QA-SORT codes sort after QA-REV, so page one keeps the revision course.
    foreach (range(1, 24) as $position) {
        Course::unguarded(fn (): Course => Course::firstOrCreate(
            ['code' => 'QA-SORT-'.str_pad((string) $position, 2, '0', STR_PAD_LEFT)],
            ['department_id' => $department->id],
        ));
    }

    $legacyProgramme = Programme::unguarded(fn (): Programme => Programme::firstOrCreate(
        ['code' => "CORE-{$suffix}"],
        ['name' => "Core test programme {$suffix}", 'department_id' => $department->id],
    ));
    $version = Curriculum::unguarded(fn (): Curriculum => Curriculum::firstOrCreate(
        ['academic_pathway_id' => $pathway->id, 'version' => 1],
        [
            'programme_id' => $legacyProgramme->id,
            'academic_programme_id' => $programme->id,
            'framework_revision' => 'Framework 2030',
            'status' => CurriculumStatus::Approved,
            'approved_by' => $approver->id,
            'approved_at' => now(),
        ],
    ));
    CurriculumCourse::unguarded(fn (): CurriculumCourse => CurriculumCourse::firstOrCreate(
        ['curriculum_id' => $version->id, 'course_id' => $assignedCourse->id],
        [
            'course_revision_id' => $revision->id,
            'academic_programme_id' => $programme->id,
            'programme_level_id' => $level->id,
            'category' => 'core',
            'requirement_mode' => 'individual',
            'credits' => '3.25000000',
            'semester_position' => 1,
        ],
    ));

    $draftCourse = $assignedCourse->replicate();
    $draftCourse->forceFill(['code' => "QA-WORK-{$suffix}"])->save();
    $draftRevision = $revision->replicate();
    $draftTitle = "Officer approval revision {$suffix}";
    $draftRevision->forceFill(['course_id' => $draftCourse->id, 'title' => $draftTitle,
        'status' => CurriculumStatus::Draft, 'approved_by' => null, 'approved_at' => null,
        'learning_outcomes' => "Explain the first principle\nApply the second principle"])->save();
    $draftVersion = $version->replicate();
    $draftVersion->forceFill(['version' => 2, 'status' => CurriculumStatus::Draft,
        'approved_by' => null, 'approved_at' => null])->save();
    $draftEntry = CurriculumCourse::where('curriculum_id', $version->id)->sole()->replicate();
    $draftEntry->forceFill(['curriculum_id' => $draftVersion->id, 'course_id' => $draftCourse->id,
        'course_revision_id' => $draftRevision->id])->save();
    $later = $draftRevision->replicate();
    $later->forceFill(['revision_number' => 2, 'title' => 'Later unreviewed definition'])->save();

    file_put_contents(
        "$run/academic-core-{$suffix}.fixture.json",
        json_encode(['revisionTitle' => $revisionTitle, 'draftTitle' => $draftTitle,
            'course' => $draftCourse->id, 'revision' => $draftRevision->id,
            'version' => $draftVersion->id, 'entry' => $draftEntry->id], JSON_THROW_ON_ERROR),
        LOCK_EX,
    );
}
