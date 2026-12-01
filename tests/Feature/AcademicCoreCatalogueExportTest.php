<?php

namespace Tests\Feature;

use App\Models\AcademicLevel;
use App\Models\Course;
use App\Models\CurriculumCourse;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\AcademicAccess;
use Tests\TestCase;

final class AcademicCoreCatalogueExportTest extends TestCase
{
    use AcademicAccess, RefreshDatabase;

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
}
