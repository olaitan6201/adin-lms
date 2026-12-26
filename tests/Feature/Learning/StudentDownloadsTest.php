<?php

namespace Tests\Feature\Learning;

use App\Models\Course;
use App\Models\LearningMaterial;
use App\Models\MaterialVersion;
use App\Models\Module;
use App\Models\Offering;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Page;
use Tests\Support\QueryLog;

class StudentDownloadsTest extends LearningTestCase
{
    /**
     * The frozen row contract the downloads table is built against. `revision` is what the device
     * library stamps on a saved copy and `materialId` is the stable file behind a replaced version, so
     * the browser can tell its copy of an older revision from the file the course now offers.
     */
    private const ROW = ['id', 'materialId', 'title', 'courseCode', 'course', 'filename', 'bytes', 'revision', 'download'];

    /** The two counts behind the "Available to save" tile. */
    private const SUMMARY = ['fileCount', 'courseCount'];

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('academic');
    }

    public function test_guest_and_non_student_cannot_open_the_student_library(): void
    {
        $this->get('/student/downloads')->assertRedirect(route('login'));
        $this->actingAs($this->teacher)->get('/student/downloads')->assertForbidden();

        $officer = User::where('email', 'officer@demo.example.test')->firstOrFail();
        $this->actingAs($officer)->get('/student/downloads')->assertForbidden();

        $plain = User::factory()->create();
        $this->actingAs($plain)->get('/student/downloads')->assertForbidden();
    }

    public function test_the_library_is_served_private_and_never_stored(): void
    {
        $this->upload();
        $headers = $this->actingAs($this->learner)->get('/student/downloads')->assertOk()->headers;

        $this->assertStringContainsString('private', (string) $headers->get('Cache-Control'));
        $this->assertStringContainsString('no-store', (string) $headers->get('Cache-Control'));
    }

    public function test_current_file_uses_authorized_route_and_disappears_after_withdrawal(): void
    {
        $version = $this->upload();
        $url = route('learning.download', [$this->offering, $version]);
        $this->actingAs($this->learner)->get('/student/downloads')->assertInertia(fn (Page $p) => $p
            ->component('Student/Downloads')->has('materials', 1)
            ->where('materials.0.download', $url)->where('materials.0.filename', 'lab.py')
            ->where('materials.0.materialId', $version->material_id)->where('materials.0.revision', 1)
            ->where('materials.0.courseCode', 'DEMO-CSC101')
            ->where('materials.0.course', 'DEMO-CSC101 · Introduction to Computing')
            ->has('summary', fn (Page $s) => $s->hasAll(...self::SUMMARY))
            ->where('summary.fileCount', 1)->where('summary.courseCount', 1)
            ->missing('materials.0.object_key'));
        $props = $this->props();
        $this->assertSame(self::ROW, array_keys($props['materials'][0]));
        $this->assertSame(self::SUMMARY, array_keys($props['summary']));
        $this->get($url)->assertDownload('lab.py');
        $this->withdraw();
        $this->assertEmptyLibrary();
        $this->get($url)->assertNotFound();
    }

    public function test_the_counts_cover_files_and_distinct_courses_not_lessons_or_versions(): void
    {
        $second = Offering::whereExternalOfferingId('DEMO-CSC102-2026-1')->firstOrFail();
        $this->upload();
        $this->upload(title: 'Lab sheet', filename: 'sheet.py');
        $this->upload($second, 'Data notes', 'data.py');
        $this->actingAs($this->learner);
        $props = $this->props();
        $codesByFile = array_column($props['materials'], 'courseCode', 'filename');
        ksort($codesByFile);

        $this->assertCount(3, $props['materials']);
        $this->assertSame([
            'data.py' => $this->courseCode($second),
            'lab.py' => $this->courseCode($this->offering),
            'sheet.py' => $this->courseCode($this->offering),
        ], $codesByFile);
        $this->assertSame(2, Course::whereIn('code', array_values($codesByFile))->count());
        $this->assertSame(3, $props['summary']['fileCount']);
        $this->assertSame(2, $props['summary']['courseCount']);
        $this->assertNotSame($props['summary']['fileCount'], $props['summary']['courseCount']);
        $this->assertNotSame($props['summary']['courseCount'], count($props['materials']));
    }

    public function test_a_course_leaves_the_count_when_its_only_file_stops_being_downloadable(): void
    {
        $second = Offering::whereExternalOfferingId('DEMO-CSC102-2026-1')->firstOrFail();
        $this->upload();
        $this->upload(title: 'Lab sheet', filename: 'sheet.py');
        $this->upload($second, 'Data notes', 'data.py');
        $this->actingAs($this->learner);
        $csc101 = $this->courseCode($this->offering);
        $data = LearningMaterial::whereTitle('Data notes')->sole();
        $lesson = Module::whereOfferingId($second->id)->sole();

        $before = $this->props();
        $this->assertSame(3, $before['summary']['fileCount']);
        $this->assertSame(2, $before['summary']['courseCount']);

        $data->forceFill(['download_allowed' => false])->save();
        $withoutFlag = $this->props();
        $this->assertSame(2, $withoutFlag['summary']['fileCount']);
        $this->assertSame(1, $withoutFlag['summary']['courseCount']);
        $this->assertSame([$csc101], array_unique(array_column($withoutFlag['materials'], 'courseCode')));

        $data->forceFill(['download_allowed' => true])->save();
        $lesson->forceFill(['kind' => 'draft:chapter'])->save();
        $unreleased = $this->props();
        $this->assertSame(2, $unreleased['summary']['fileCount']);
        $this->assertSame(1, $unreleased['summary']['courseCount']);
        $this->assertSame([$csc101], array_unique(array_column($unreleased['materials'], 'courseCode')));
    }

    public function test_student_cannot_discover_locked_restricted_or_unpublished_materials(): void
    {
        $version = $this->upload();
        $material = $version->material;
        $lesson = $material->module;
        $prior = Module::factory()->create(['offering_id' => $this->offering->id, 'position' => 2]);
        $this->actingAs($this->learner);
        $lesson->forceFill(['prerequisite_id' => $prior->id])->save();
        $this->assertEmptyLibrary();
        $lesson->forceFill(['prerequisite_id' => null, 'kind' => 'draft:chapter'])->save();
        $this->assertEmptyLibrary();
        $lesson->forceFill(['kind' => 'chapter'])->save();
        $material->forceFill(['opens_at' => now()->addDay()])->save();
        $this->assertEmptyLibrary();
        $material->forceFill(['opens_at' => null, 'download_allowed' => false])->save();
        $this->assertEmptyLibrary();
        $material->forceFill(['download_allowed' => true, 'restrictions' => ['restricted']])->save();
        $this->assertEmptyLibrary();
        $material->forceFill(['restrictions' => null])->save();
        $this->offering->forceFill(['status' => 'unpublished'])->save();
        $this->assertEmptyLibrary();
    }

    public function test_unvalidated_missing_and_superseded_files_are_not_offered(): void
    {
        $version = $this->upload();
        $file = $version->file;
        $this->actingAs($this->learner);
        $file->forceFill(['validation_status' => 'pending'])->save();
        $this->assertEmptyLibrary();
        $file->forceFill(['validation_status' => 'validated'])->save();
        MaterialVersion::factory()->create(['material_id' => $version->material_id, 'revision' => 2]);
        $this->assertEmptyLibrary();
        MaterialVersion::whereMaterialId($version->material_id)->whereRevision(2)->delete();
        Storage::disk('academic')->delete($file->object_key);
        $this->assertEmptyLibrary();
    }

    public function test_the_release_rule_rides_in_the_listing_read_rather_than_a_check_per_file(): void
    {
        $this->upload();
        $alone = $this->reads();
        foreach (['Beta', 'Gamma', 'Delta'] as $title) {
            $this->upload(title: $title, filename: strtolower($title).'.py');
        }

        $crowded = $this->reads();
        $this->assertSame($alone['listingQueries'], $crowded['listingQueries'], 'More files must not mean more reads.');
        $this->assertSame(1, $crowded['listingQueries']);
        foreach (['"learning_materials"."restrictions" is null', '"lesson"."kind" not like', '"files"."object_key" like'] as $predicate) {
            $this->assertStringContainsString($predicate, $crowded['listing'], "The listing read no longer carries {$predicate}.");
        }
    }

    /** Posts a downloadable file to the sole lesson of an offering. */
    private function upload(?Offering $offering = null, string $title = 'Lab notes', string $filename = 'lab.py'): MaterialVersion
    {
        $offering ??= $this->offering;
        $lesson = Module::whereOfferingId($offering->id)->sole();
        $this->actingAs($this->teacher)->post(route('learning.revisions.store', [$offering, $lesson]), [
            'title' => $title, 'download_allowed' => 1,
            'file' => UploadedFile::fake()->createWithContent($filename, "print('lab')"),
        ])->assertSessionHasNoErrors()->assertRedirect();

        return MaterialVersion::whereMaterialId(LearningMaterial::whereTitle($title)->sole()->id)->sole();
    }

    /**
     * The library page read once, with the SQL that listed the versions.
     *
     * @return array{reads: int, listing: string}
     */
    private function reads(): array
    {
        $this->actingAs($this->learner);
        DB::enableQueryLog();
        DB::flushQueryLog();
        $this->get('/student/downloads')->assertOk();
        $log = QueryLog::lines();
        DB::disableQueryLog();
        $entry = collect($log)->first(fn (array $line): bool => str_contains($line['query'], 'from "material_versions"'));

        return ['reads' => count($log), 'listingQueries' => count(collect($log)->filter(fn (array $line): bool => str_contains($line['query'], 'from "material_versions"'))), 'listing' => $entry['query'] ?? ''];
    }

    /** @return array<string, mixed> */
    private function props(): array
    {
        return $this->get('/student/downloads')->assertOk()->viewData('page')['props'];
    }

    /** The code the courses table holds for the course behind an offering. */
    private function courseCode(Offering $offering): string
    {
        return $offering->load('curriculumCourse.course')->curriculumCourse->course->code;
    }

    private function assertEmptyLibrary(): void
    {
        $this->get('/student/downloads')->assertInertia(fn (Page $p) => $p
            ->has('materials', 0)
            ->has('summary', fn (Page $s) => $s->hasAll(...self::SUMMARY))
            ->where('summary.fileCount', 0)->where('summary.courseCount', 0));
    }
}
