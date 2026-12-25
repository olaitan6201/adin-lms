<?php

namespace Tests\Feature\Learning;

use App\Enums\UploadRuleGroup;
use App\Models\File;
use App\Models\LearningMaterial;
use App\Models\MaterialVersion;
use App\Models\Module;
use App\Services\Learning\PrivateUpload;
use App\Services\Learning\ResourceFileFormat;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\UploadFixtures;

/**
 * Every file type the institution allow-list claims, taken through the lecturer's own upload door.
 *
 * The panel promises that each extension it lists is one the server can check, and the check is a signature
 * rather than a name, so a claim is only as good as a genuine file of that format arriving and being stored
 * privately — or refused before a byte is written. Four representative uploads cannot tell a claim from a
 * coincidence; this walks the whole list.
 */
class UploadFormatMatrixTest extends LearningTestCase
{
    use UploadFixtures;

    /** The media type a genuine file of a signature-checked format is stored as. */
    private const SIGNATURE = [
        'pdf' => 'application/pdf',
        'doc' => 'application/msword',
        'xls' => 'application/vnd.ms-excel',
        'png' => 'image/png',
        'jpg' => 'image/jpeg',
        'jpeg' => 'image/jpeg',
        'webp' => 'image/webp',
        'mp3' => 'audio/mpeg',
        'wav' => 'audio/x-wav',
        'webm' => 'video/webm',
        'mp4' => 'video/mp4',
        'docx' => 'application/zip',
        'xlsx' => 'application/zip',
        'pptx' => 'application/zip',
        'zip' => 'application/zip',
    ];

    /** Admitted for decoding as text, so the stored type follows the host's file magic rather than a name. */
    private const TEXTUAL = ['txt', 'csv', 'py', 'c', 'cpp', 'java', 'js', 'ts', 'css', 'json', 'sql'];

    /**
     * A real PowerPoint container is named from the persist directory inside its stream, which no synthesized
     * file carries, so this is the one claimed format the matrix can only prove as a refusal.
     */
    private const UNSYNTHESIZABLE = ['ppt'];

    public static function claimedExtensions(): array
    {
        $rows = [];

        foreach (UploadRuleGroup::cases() as $group) {
            foreach ($group->extensions() as $extension) {
                $rows["{$group->value}: {$extension}"] = [$extension];
            }
        }

        return $rows;
    }

    #[DataProvider('claimedExtensions')]
    public function test_a_genuine_file_of_every_claimed_format_is_stored_privately_and_whole(string $extension): void
    {
        Storage::fake('academic');
        $this->actingAs($this->teacher);
        $lesson = Module::whereOfferingId($this->offering->id)->sole();
        $before = File::count();
        $filename = "week-one.{$extension}";
        $bytes = $this->genuine($extension);

        $response = $this->post(route('learning.revisions.store', [$this->offering, $lesson]), [
            'title' => "Week one {$extension}",
            'download_allowed' => true,
            'file' => UploadedFile::fake()->createWithContent($filename, $bytes),
        ]);

        if (in_array($extension, self::UNSYNTHESIZABLE, true)) {
            $response->assertSessionHasErrors([
                'file' => 'Choose a supported file with a matching format and a safe filename.',
            ]);
            $this->assertSame($before, File::count(), "A refused {$extension} upload still wrote a file row.");
            $this->assertSame([], Storage::disk('academic')->allFiles());
            $this->assertSame(0, LearningMaterial::where('module_id', $lesson->id)->whereTitle("Week one {$extension}")->count());

            return;
        }

        $response->assertSessionHasNoErrors();
        $stored = File::where('filename', $filename)->sole();
        $this->assertSame($before + 1, File::count());
        $this->assertSame(strlen($bytes), $stored->size_bytes);
        $this->assertSame(hash('sha256', $bytes), $stored->checksum);
        $this->assertSame(PrivateUpload::VALIDATED, $stored->validation_status);
        $this->assertTrue(str_starts_with($stored->object_key, PrivateUpload::DIRECTORY.'/'));
        $this->assertTrue(Storage::disk('academic')->exists($stored->object_key));

        if (in_array($extension, self::TEXTUAL, true)) {
            $this->assertTextualMedia($stored->media_type, $extension);
        } else {
            $this->assertSame(self::SIGNATURE[$extension], $stored->media_type);
        }

        $material = LearningMaterial::where('module_id', $lesson->id)->whereTitle("Week one {$extension}")->sole();
        $this->assertSame($stored->id, MaterialVersion::where('material_id', $material->id)->sole()->file_id);
    }

    public function test_every_extension_the_panel_lists_is_one_the_validator_can_check(): void
    {
        $format = app(ResourceFileFormat::class);

        foreach (UploadRuleGroup::cases() as $group) {
            foreach ($group->extensions() as $extension) {
                $this->assertTrue(
                    $format->accepts($extension),
                    "The {$group->value} panel lists {$extension}, which the format validator cannot check.",
                );
            }
        }
    }

    /** @return string the shortest bytes that genuinely are this format */
    private function genuine(string $extension): string
    {
        return self::genuineBytes()[$extension] ?? $this->fail("The fixture table has no genuine {$extension} file.");
    }

    private function assertTextualMedia(?string $media, string $extension): void
    {
        $this->assertNotNull($media, "The {$extension} upload was stored without a media type.");
        $this->assertTrue(
            str_starts_with($media, 'text/') || in_array($media, ['application/json', 'application/javascript'], true),
            "A {$extension} file was stored as {$media}, which is not text.",
        );
    }
}
