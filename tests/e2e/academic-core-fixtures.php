<?php

use App\Models\AcademicPathway;
use App\Models\AcademicProgramme;
use App\Models\Department;
use App\Models\ProgrammeLevel;
use App\Models\Specialization;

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
    AcademicPathway::query()->firstOrCreate([
        'specialization_id' => $specialization->id,
        'academic_programme_id' => $programme->id,
    ]);
    ProgrammeLevel::query()->firstOrCreate(
        ['academic_programme_id' => $programme->id, 'code' => '100'],
        ['label' => "Core test level {$suffix}", 'position' => 1],
    );

    // Labels mirror the option names the academic core register renders, so the
    // journey selects them without scraping the screen.
    file_put_contents(
        "$run/academic-core-{$suffix}.fixture.json",
        json_encode([
            'department' => "{$department->name} ($department->code)",
            'specialization' => $specialization->name,
            'level' => "Core test level {$suffix}",
        ], JSON_THROW_ON_ERROR),
        LOCK_EX,
    );
}
