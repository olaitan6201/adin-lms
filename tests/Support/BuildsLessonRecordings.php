<?php

namespace Tests\Support;

use App\Models\LearningMaterial;
use App\Models\MaterialVersion;
use App\Models\Module;
use Illuminate\Http\UploadedFile;

/**
 * A lesson material that carries a real file, written through the content desk, plus the two things a
 * delivery test needs to read it back: the revision row a page handed for it, and an address nobody else
 * can guess.
 *
 * The byte strings are the shortest ones `ResourceFileFormat` accepts, because the private validator trusts
 * what libmagic reads rather than the extension. Use inside a class that extends
 * Tests\Feature\Learning\LearningTestCase, which seeds the demo campus, and fake the `academic` disk.
 */
trait BuildsLessonRecordings
{
    /** Bytes libmagic reads as video/mp4. */
    protected const MP4 = "\x00\x00\x00\x18".'ftyp'.'isom'."\x00\x00\x02\x00".'isom'.'mp42'."\x00\x00\x00\x00";

    /** Bytes libmagic reads as audio/mpeg. */
    protected const MP3 = 'ID3'."\x03\x00\x00\x00\x00\x00\x00"."\xff\xfb\x90\x00";

    /** A one-pixel PNG, which libmagic reads as image/png. */
    protected const PNG = "\x89PNG\r\n\x1a\n"
        ."\x00\x00\x00\x0d".'IHDR'."\x00\x00\x00\x01\x00\x00\x00\x01\x08\x06\x00\x00\x00\x1f\x15\xc4\x89"
        ."\x00\x00\x00\x0a".'IDAT'."x\x9cc\x00\x01\x00\x00\x05\x00\x01\r\n\x2d\xb4"
        ."\x00\x00\x00\x00".'IEND'."\xaeB\x60\x82";

    protected const DOCUMENT = "print('lab')\n";

    /** Posts a material revision to the offering's sole lesson as the lecturer. */
    protected function attach(string $title, string $filename, string $bytes, bool $downloads): MaterialVersion
    {
        $lesson = Module::whereOfferingId($this->offering->id)->sole();
        $this->actingAs($this->teacher)
            ->post(route('learning.revisions.store', [$this->offering, $lesson]), [
                'title' => $title,
                'download_allowed' => $downloads ? 1 : 0,
                'file' => UploadedFile::fake()->createWithContent($filename, $bytes),
            ])
            ->assertSessionHasNoErrors()
            ->assertRedirect();

        return MaterialVersion::whereMaterialId(LearningMaterial::whereTitle($title)->sole()->id)->sole();
    }

    /**
     * The revision the given page hands for this material, read as whoever the test is acting as.
     *
     * @return array<string, mixed>
     */
    protected function shown(string $page, MaterialVersion $version): array
    {
        $lessons = $this->get($page)->assertOk()->viewData('page')['props']['lessons'];

        foreach ($lessons as $lesson) {
            foreach ($lesson['materials'] as $material) {
                if ($material['id'] === (string) $version->material_id) {
                    return $material['versions'][0];
                }
            }
        }

        $this->fail("The page {$page} does not list material {$version->material_id}.");
    }

    /** The attachment door refuses a recording from every angle, whichever query a person appends. */
    protected function assertNeverAttachment(string $file): void
    {
        $this->get($file)->assertNotFound();
        $this->get($file.'?preview=1')->assertNotFound();
        $this->get($file.'?preview=1&caption=0')->assertNotFound();
    }

    /** Drops the acting account so the next request really comes from a signed-out browser. */
    protected function asGuest(): void
    {
        $this->app['auth']->guard(config('auth.defaults.guard'))->forgetUser();
    }
}
