<?php

namespace Tests\Feature;

use App\Enums\CurriculumStatus;
use App\Models\AcademicLevel;
use App\Models\Course;
use App\Models\Curriculum;
use App\Models\CurriculumCourse;
use App\Models\ProgrammeLevel;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Support\AcademicAccess;
use Tests\Support\BuildsCoreCompatibilityGraph;
use Tests\TestCase;

final class AcademicCoreCatalogueExportTest extends TestCase
{
    use AcademicAccess, BuildsCoreCompatibilityGraph, RefreshDatabase;

    public function test_the_export_streams_every_page_with_the_catalogue_columns(): void
    {
        $this->academicUser('super_admin');
        $level = AcademicLevel::factory()->create(['label' => 'Year one']);
        $course = Course::factory()->create(['code' => 'ABC101']);
        CurriculumCourse::factory()->create([
            'course_id' => $course->id,
            'title' => '=Injected title',
            'credits' => '3.0',
            'level_id' => $level->id,
        ]);
        foreach (range(1, 30) as $position) {
            Course::factory()->create(['code' => 'EXP-'.str_pad((string) $position, 2, '0', STR_PAD_LEFT)]);
        }

        $response = $this->get(route('admin.academic-core.export'))
            ->assertOk()
            ->assertDownload('curriculum-catalogue.csv');
        $response->assertHeader('content-type', 'text/csv; charset=UTF-8');
        $rows = $this->rows($response->streamedContent());

        $this->assertSame(['Code', 'Title', 'Units', 'Level', 'Semester', 'Type', 'Prerequisite', 'State'], $rows[0]);
        $this->assertSame(['ABC101', "'=Injected title", '3', 'Year one', '1', 'Compulsory', '', 'Draft'], $rows[1]);
        $this->assertCount(32, $rows);
        $this->assertSame('EXP-30', $rows[31][0]);
    }

    public function test_the_export_honours_the_catalogue_filters(): void
    {
        $this->academicUser('super_admin');
        $version = $this->pathwayVersion(CurriculumStatus::Approved);
        $this->placed($version, 'ACC201', 'Year one', 1, '100');
        $this->placed($version, 'ACC202', 'Year two', 2, '200');
        Course::factory()->create(['code' => 'ALG101']);

        $response = $this->get(route('admin.academic-core.export', ['level' => 'Year two', 'semester' => 2]))
            ->assertOk()
            ->assertDownload('curriculum-catalogue.csv');
        $rows = $this->rows($response->streamedContent());

        $this->assertCount(2, $rows);
        $this->assertSame('ACC202', $rows[1][0]);
    }

    public function test_the_export_is_closed_to_actors_without_curriculum_access(): void
    {
        $this->getJson(route('admin.academic-core.export'))->assertUnauthorized();
        $this->academicUser('ict_admin');

        $this->get(route('admin.academic-core.export'))->assertForbidden();
    }

    /** @return list<list<string>> */
    private function rows(string $content): array
    {
        return array_map(
            fn (string $line): array => str_getcsv($line, escape: ''),
            preg_split('/\r\n|\n/', trim($content)),
        );
    }

    private function placed(Curriculum $version, string $code, string $level, int $semester, string $levelCode): void
    {
        $course = Course::factory()->create(['code' => $code]);
        $programmeLevel = ProgrammeLevel::factory()->create([
            'academic_programme_id' => $version->academic_programme_id,
            'position' => 1,
            'label' => $level,
            'code' => $levelCode,
        ]);
        $revisionId = (string) Str::uuid7();
        DB::table('course_revisions')->insert([
            'id' => $revisionId,
            'course_id' => $course->id,
            'revision_number' => 1,
            'title' => "$code revision 1",
            'description' => 'Revision description.',
            'standard_units' => '3.00000000',
            'status' => CurriculumStatus::Approved->value,
        ]);
        CurriculumCourse::factory()->create([
            'curriculum_id' => $version->id,
            'course_id' => $course->id,
            'course_revision_id' => $revisionId,
            'academic_programme_id' => $version->academic_programme_id,
            'programme_level_id' => $programmeLevel->id,
            'category' => 'core',
            'requirement_mode' => 'individual',
            'credits' => '3.00000000',
            'title' => null,
            'description' => null,
            'level_id' => null,
            'compulsory' => null,
            'semester_position' => $semester,
        ]);
    }
}
