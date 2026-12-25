<?php

namespace Tests\Feature\Learning;

use App\Enums\ContentUploadAction;
use App\Enums\UploadRuleGroup;
use App\Models\AuditLog;
use App\Models\File;
use App\Models\LearningMaterial;
use App\Models\MaterialVersion;
use App\Models\Module;
use App\Services\Learning\UploadAllowList;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\UploadFixtures;

/**
 * The refusals around the format matrix: a name that does not match its bytes, a file over the advertised
 * ceiling, an executable no institution setting may admit, an unsafe file name and a link that is not https.
 *
 * Each refusal has to happen before anything is written, because a rejected upload that leaves a row, a
 * stored object or an auditable event behind it is a different outcome for the next person reading the desk.
 */
class UploadRefusalTest extends LearningTestCase
{
    use UploadFixtures;

    public function test_the_matrix_refusals_leave_nothing_behind(): void
    {
        Storage::fake('academic');
        $this->actingAs($this->teacher);
        $lesson = Module::whereOfferingId($this->offering->id)->sole();
        $files = File::count();
        $formatMessage = 'Choose a supported file with a matching format and a safe filename.';

        $this->assertRefused($lesson, 'slides.pdf', self::PNG, $formatMessage);
        $this->assertRefused($lesson, 'figure.png', self::TEXT, $formatMessage);
        $this->assertRefused($lesson, 'paper.doc', self::TEXT, $formatMessage);
        $this->assertRefused($lesson, 'notes.docx', self::officePackage('xl/workbook.xml'), $formatMessage);
        $this->assertRefused($lesson, 'clip.mp3', self::MP4, $formatMessage);
        $this->assertRefused($lesson, str_repeat('a', 195).'.pdf', self::PDF, $formatMessage, 'Long name');
        $this->assertRefused($lesson, "week\none.pdf", self::PDF, $formatMessage, 'Newline name');

        $this->assertSame($files, File::count());
        $this->assertSame([], Storage::disk('academic')->allFiles());
        $this->assertSame(0, LearningMaterial::where('module_id', $lesson->id)->whereIn('title', [
            'slides.pdf', 'figure.png', 'paper.doc', 'notes.docx', 'clip.mp3',
        ])->count());
    }

    public function test_the_size_ceiling_the_panel_advertises_is_the_one_the_door_applies(): void
    {
        Storage::fake('academic');
        $this->actingAs($this->teacher);
        $lesson = Module::whereOfferingId($this->offering->id)->sole();
        $files = File::count();
        $kiB = UploadAllowList::MAX_SIZE_MIB * 1024;

        $this->post($this->door($lesson), [
            'title' => 'Largest annex',
            'download_allowed' => true,
            'file' => UploadedFile::fake()->createWithContent('annex.pdf', self::PDF.str_repeat('%', $kiB * 1024 - 49)),
        ])->assertSessionHasNoErrors();
        $this->assertSame($kiB, intdiv((int) File::where('filename', 'annex.pdf')->value('size_bytes'), 1024));

        $this->post($this->door($lesson), [
            'title' => 'Annex scan',
            'download_allowed' => true,
            'file' => UploadedFile::fake()->createWithContent('scan.pdf', self::PDF.str_repeat('%', ($kiB + 1) * 1024 - 49)),
        ])->assertSessionHasErrors('file');

        $this->assertSame($files + 1, File::count());
        $this->assertSame(0, LearningMaterial::where('title', 'Annex scan')->count());
    }

    #[DataProvider('neverAdmitted')]
    public function test_an_executable_is_refused_as_an_executable_and_recorded(string $extension): void
    {
        Storage::fake('academic');
        $this->actingAs($this->teacher);
        $lesson = Module::whereOfferingId($this->offering->id)->sole();
        $files = File::count();

        $this->assertRefused($lesson, "tool.{$extension}", self::PDF, 'This file type is not on the institution upload allow-list.');
        $this->assertSame($files, File::count());

        $audit = AuditLog::where('action', ContentUploadAction::UploadRejected->value)
            ->where('subject_key', 'modules:'.$lesson->id)
            ->latest('occurred_at')
            ->sole();
        $this->assertSame('executable-type', $audit->details['reason']);
        $this->assertSame($extension, $audit->details['extension']);
    }

    public static function neverAdmitted(): array
    {
        $rows = [];

        foreach (UploadRuleGroup::NEVER as $extension) {
            $rows[$extension] = [$extension];
        }

        return $rows;
    }

    public function test_a_type_the_institution_never_listed_is_refused_as_outside_the_allow_list(): void
    {
        Storage::fake('academic');
        $this->actingAs($this->teacher);
        $lesson = Module::whereOfferingId($this->offering->id)->sole();

        $this->assertRefused($lesson, 'plan.dwg', self::PDF, 'This file type is not on the institution upload allow-list.');
        $this->assertRefused($lesson, 'README', self::TEXT, 'This file type is not on the institution upload allow-list.');

        $reasons = AuditLog::where('action', ContentUploadAction::UploadRejected->value)
            ->where('subject_key', 'modules:'.$lesson->id)
            ->pluck('details')
            ->pluck('reason');
        $this->assertSame(['outside-allow-list', 'missing-extension'], $reasons->all());
    }

    public function test_a_link_is_admitted_only_over_https_and_needs_no_file(): void
    {
        Storage::fake('academic');
        $this->actingAs($this->teacher);
        $lesson = Module::whereOfferingId($this->offering->id)->sole();
        $files = File::count();

        $this->post($this->door($lesson), [
            'title' => 'Lab simulator',
            'download_allowed' => false,
            'external_url' => 'https://sim.example.test/lab/one',
        ])->assertSessionHasNoErrors();

        foreach (['http://sim.example.test/lab/one', 'javascript:alert(1)'] as $url) {
            $this->post($this->door($lesson), [
                'title' => 'Unsafe link',
                'download_allowed' => false,
                'external_url' => $url,
            ])->assertSessionHasErrors('external_url');
        }

        $version = MaterialVersion::whereHas('material', fn ($query) => $query->where('title', 'Lab simulator'))->sole();
        $this->assertSame('https://sim.example.test/lab/one', $version->external_url);
        $this->assertNull($version->file_id);
        $this->assertSame($files, File::count());
    }

    private function door(Module $lesson): string
    {
        return route('learning.revisions.store', [$this->offering, $lesson]);
    }

    private function assertRefused(Module $lesson, string $filename, string $bytes, string $message, ?string $title = null): void
    {
        $this->post($this->door($lesson), [
            'title' => $title ?? pathinfo($filename, PATHINFO_FILENAME),
            'download_allowed' => true,
            'file' => UploadedFile::fake()->createWithContent($filename, $bytes),
        ])->assertSessionHasErrors(['file' => $message]);
    }
}
