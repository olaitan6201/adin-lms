<?php

namespace Tests\Feature\Assessment;

use App\Enums\Assessment\IntegrityEvent;
use App\Models\AuditLog;
use App\Models\Examination;
use App\Models\ExaminationAttempt;
use App\Services\Assessment\SebConfig;
use Illuminate\Testing\TestResponse;
use Tests\Support\BuildsStrictHall;

/**
 * A sitting that is only sat inside Safe Exam Browser: the file the hall hands out, the client check that file
 * makes possible, and the door that stays shut for every other browser.
 *
 * The permitted key is the 64 Base16 characters the SEB client prints, and a request is dressed the way the
 * specification says the client dresses it — the SHA256 of the absolute URL and that key, in that order
 * (https://safeexambrowser.org/developer/documents/SEB-Specification-BrowserExamKey.pdf).
 */
final class SebSittingTest extends AssessmentCase
{
    use BuildsStrictHall;

    /** A build this sitting permits. */
    private const PERMITTED = '81aad4ab9dfd447cc479e6a4a7c9a544e2cafc7f3adeb68b2a21efad68eca4dc';

    /** A build that exists but was never listed. */
    private const FOREIGN = '000000000000000000000000000000000000000000000000000000000000000f';

    public function test_the_policy_renders_the_same_bytes_until_a_switch_moves(): void
    {
        $exam = $this->seated();
        $bytes = $this->file($exam);

        $this->assertSame($bytes, $this->file($exam), 'The same sitting and the same policy are the same file, byte for byte.');
        $this->assertStringStartsWith("\x1f\x8b", $bytes, 'A .seb file is a gzip archive, and this one carries the plain prefix inside.');

        $this->conditions($exam, ['require_fullscreen' => 0]);
        $this->assertNotSame($bytes, $this->file($exam), 'A switch the hall moved moves the file the candidate opens.');

        $listed = Examination::readLockdown(['seb_keys' => [self::PERMITTED, '  '.self::PERMITTED."\n", 'not-a-key', str_repeat('a', 64)]]);
        $this->assertSame([self::PERMITTED, str_repeat('a', 64)], $listed['seb_keys'], 'Keys are trimmed, deduplicated, sorted; anything that is not a key is dropped.');

        $this->as($this->marker)->post('/examinations/'.$exam->id.'/integrity', ['seb_keys' => ['short']])->assertSessionHasErrors('seb_keys.0');
        $this->assertSame([self::PERMITTED], $exam->fresh()->lockdown()['seb_keys'], 'A malformed key is refused at the door, never stored quietly.');
    }

    public function test_every_hall_switch_writes_the_documented_setting_it_stands_for(): void
    {
        $exam = $this->seated();
        $always = ['startURL', 'sebConfigPurpose', 'sendBrowserExamKey', 'browserURLSalt'];
        $standing = [
            'require_fullscreen' => 'browserViewMode',
            'block_devtools' => 'allowDeveloperConsole',
            'prevent_copy' => 'enablePrivateClipboard',
            'prevent_print' => 'downloadPDFFiles',
            'block_tab_switching' => 'allowSwitchToApplications',
            'auto_submit_on_breach' => 'showQuitButton',
        ];
        $plist = simplexml_load_string(SebConfig::document($exam->fresh()));

        $this->assertNotFalse($plist, 'The settings are an Apple property list, or the browser reads nothing.');

        foreach ($always as $key) {
            $this->assertArrayHasKey($key, $this->settings($exam), $key.' is written for every sitting.');
            $this->assertCount(1, $plist->xpath('//key[.="'.$key.'"]'), 'The file names '.$key.' exactly once.');
        }

        foreach ($standing as $switch => $setting) {
            $this->conditions($exam, [$switch => 1]);
            $this->assertArrayHasKey($setting, $this->settings($exam), 'A hall that sets '.$switch.' writes '.$setting.'.');
            $this->conditions($exam, [$switch => 0]);
            $this->assertArrayNotHasKey($setting, $this->settings($exam), 'A switch that is off invents no setting: the client keeps its documented default.');
            $this->conditions($exam, [$switch => 1]);
        }
    }

    public function test_a_key_the_sitting_does_not_list_starts_nothing(): void
    {
        $exam = $this->seated();
        $this->accept($exam);
        $door = route('assessment.start', $exam);

        $this->as($this->candidate())->post($door)->assertForbidden();
        $this->as($this->candidate())->withHeader(SebConfig::HEADER, $this->presented($door, self::FOREIGN))->post($door)->assertForbidden();
        $this->assertSame(0, ExaminationAttempt::count(), 'A client that is not a permitted build never gets an attempt to continue.');
        $this->assertSame(1, AuditLog::where('action', IntegrityEvent::SebRefused->value)->count(), 'The refusal reaches the integrity ledger once, however many times it knocked.');
    }

    public function test_a_permitted_key_sits_the_paper_and_is_recorded_once(): void
    {
        $exam = $this->seated();
        $this->accept($exam);
        $attempt = $this->sat($exam);

        foreach ([$attempt, $attempt] as $open) {
            $this->paper($open)->assertOk();
        }

        $this->assertSame(1, AuditLog::where('action', IntegrityEvent::SebClient->value)->count(), 'The desk learns the paper was sat inside SEB once, not once per request.');
        $this->assertSame('active', $attempt->fresh()->state->value);
    }

    public function test_a_sitting_that_never_asked_for_seb_is_still_sat_by_an_ordinary_browser(): void
    {
        $exam = $this->strictSitting();
        $this->assertFalse($exam->lockdown()['require_seb'], 'A sitting that does not ask for SEB asks for nothing.');
        $this->accept($exam);
        $attempt = $this->open($exam);

        $this->as($this->candidate())->get(route('assessment.paper', $attempt))->assertOk();
        $this->assertSame(0, AuditLog::whereIn('action', [IntegrityEvent::SebClient->value, IntegrityEvent::SebRefused->value])->count(), 'An inert gate writes nothing about the browser it did not check.');
    }

    public function test_the_gate_explains_itself_instead_of_failing(): void
    {
        $attempt = $this->sat($this->seated());

        $refused = $this->as($this->candidate())->get(route('assessment.paper', $attempt))->assertForbidden();
        $refused->assertSee('Safe Exam Browser', false);
        $refused->assertViewHas('page', fn (array $page): bool => $page['component'] === 'Errors/AccessError' && $page['props']['status'] === 403);
        $this->assertSame('active', $attempt->fresh()->state->value, 'A turned-away client leaves the sitting exactly where it was.');
    }

    public function test_the_candidate_door_opens_only_inside_the_window(): void
    {
        $exam = $this->seated();
        $door = route('assessment.seb.config', $exam);
        $held = $this->as($this->candidate())->get($door)->assertOk();

        $held->assertHeader('Content-Type', 'application/octet-stream');
        $held->assertDownload(SebConfig::filename($exam));
        $this->assertSame($this->file($exam), $held->getContent());
        $this->assertMatchesRegularExpression('/\bno-store\b/', (string) $held->headers->get('Cache-Control'), 'The settings of a sitting are never cached, whichever order the session wrote them in.');
        $this->assertMatchesRegularExpression('/\bprivate\b/', (string) $held->headers->get('Cache-Control'));

        $exam->forceFill(['opens_at' => now()->addDay()])->save();
        $this->as($this->candidate())->get($door)->assertNotFound();
    }

    public function test_the_desk_reads_the_same_bytes_the_candidate_downloads(): void
    {
        $exam = $this->seated();
        $desk = $this->as($this->marker)->get(route('assessment.integrity.seb.config', $exam))->assertOk();

        $this->assertSame($this->file($exam), $desk->getContent(), 'What the lecturer hands out before the sitting is what the hall serves during it.');
        $this->as($this->candidate())->get(route('assessment.integrity.seb.config', $exam))->assertForbidden();
    }

    public function test_both_pages_name_the_gate_in_the_shape_their_components_read(): void
    {
        $exam = $this->seated();
        $attempt = $this->sat($exam);
        $paper = $this->props($this->paper($attempt)->assertOk());

        $this->assertSame(['required', 'configUrl', 'launchUrl', 'helpUrl'], array_keys($paper['seb']));
        $this->assertTrue($paper['seb']['required']);
        $this->assertSame($this->hostAndPath(route('assessment.seb.config', $exam, absolute: true)),
            $this->hostAndPath($paper['seb']['launchUrl']), 'The launch link is the file address with only its scheme swapped.');
        $this->assertStringNotContainsString('%', $paper['seb']['launchUrl'], 'An encoded URL is a host that cannot exist, and it would bury the query string SEB transfers itself.');
        $this->assertSame('sebs://exam.test/seb/config', SebConfig::launchUrl('https://exam.test/seb/config'), 'sebs:// is the form that forces https.');
        $this->assertSame('seb://exam.test/seb/config', SebConfig::launchUrl('http://exam.test/seb/config'), 'seb:// carries a plain http file.');
        $this->assertArrayNotHasKey('seb_keys', $paper['integrity'], 'A candidate holding a permitted key can answer the request hash from any browser.');
        $this->assertArrayNotHasKey('seb_certificate', $paper['integrity'], 'Naming the identity a file is sealed to invites the private key to be asked for beside it.');

        $desk = $this->page($this->marker, route('assessment.integrity', $exam));

        $this->assertSame(['required', 'keys', 'certificate', 'configUrl'], array_keys($desk['seb']));
        $this->assertSame([self::PERMITTED], $desk['seb']['keys'], 'The desk is seeded with the keys the sitting has, the list it writes back.');
        $this->assertNull($desk['seb']['certificate'], 'A sitting with no identity is seeded with an empty box, which is the answer the desk writes back.');
        $this->assertSame(route('assessment.integrity.seb.config', $exam), $desk['seb']['configUrl']);
    }

    /**
     * The desk round-trips its key list: a save that changes nothing keeps every key, and a line removed takes
     * that build away. The panel is seeded from the page above, so an untouched box cannot paste back empty and
     * revoke a sitting that is about to run — which is only safe because the whole list travels each save.
     */
    public function test_the_desk_rewrites_the_key_list_it_was_handed_and_revokes_what_it_drops(): void
    {
        $exam = $this->seated();
        $other = str_repeat('b', 64);
        $this->as($this->marker)->post('/examinations/'.$exam->id.'/integrity', ['seb_keys' => [self::PERMITTED, $other]])
            ->assertSessionHasNoErrors();
        $this->assertSame([self::PERMITTED, $other], $exam->fresh()->lockdown()['seb_keys']);

        $desk = $this->page($this->marker, route('assessment.integrity', $exam));
        $this->assertSame([self::PERMITTED, $other], $desk['seb']['keys']);

        $this->as($this->marker)->post('/examinations/'.$exam->id.'/integrity', ['seb_keys' => $desk['seb']['keys']])
            ->assertSessionHasNoErrors();
        $this->assertSame([self::PERMITTED, $other], $exam->fresh()->lockdown()['seb_keys'], 'Reading the desk out and posting it back is not a change.');

        $this->as($this->marker)->post('/examinations/'.$exam->id.'/integrity', ['seb_keys' => [self::PERMITTED]])
            ->assertSessionHasNoErrors();
        $this->assertSame([self::PERMITTED], $exam->fresh()->lockdown()['seb_keys'], 'A build deleted from the list stops being permitted.');

        $door = route('assessment.start', $exam);
        $this->accept($exam);
        $this->as($this->candidate())->withHeader(SebConfig::HEADER, $this->presented($door, $other))->post($door)->assertForbidden();
    }

    /** The strict hall, SEB-only, with one permitted build listed. */
    private function seated(): Examination
    {
        $this->strictSitting(['require_seb' => 1, 'seb_keys' => [self::PERMITTED]]);

        return Examination::sole();
    }

    /**
     * The sitting as the hall holds it.
     *
     * A conditions write lands on the row, never on the copy in this test's hand, so the file is always read
     * from the stored policy the door itself would serve.
     */
    private function file(Examination $exam): string
    {
        return SebConfig::file(Examination::findOrFail($exam->id));
    }

    /** @return array<string, bool|int|string> */
    private function settings(Examination $exam): array
    {
        return SebConfig::settings(Examination::findOrFail($exam->id));
    }

    /** Whatever a link points at once its scheme is set aside: the host and path SEB would dial. */
    private function hostAndPath(string $address): string
    {
        return (string) preg_replace('#^[a-z]+://#', '', $address);
    }

    /** The header a SEB client puts on a request for this URL, built from the key it was configured with. */
    private function presented(string $url, string $key): string
    {
        return hash('sha256', $url.$key);
    }

    /** An attempt started the only way an SEB sitting starts it: through the browser, with its key. */
    private function sat(Examination $exam): ExaminationAttempt
    {
        $door = route('assessment.start', $exam);
        $this->accept($exam);
        $this->as($this->candidate())->withHeader(SebConfig::HEADER, $this->presented($door, self::PERMITTED))
            ->post($door, ['fullscreen_confirmed' => '1'])->assertRedirect();

        return ExaminationAttempt::sole();
    }

    /** The candidate's own paper, asked for as the permitted browser would ask for it. */
    private function paper(ExaminationAttempt $attempt): TestResponse
    {
        $url = route('assessment.paper', $attempt);

        return $this->as($this->candidate())->withHeader(SebConfig::HEADER, $this->presented($url, self::PERMITTED))->get($url);
    }

    /**
     * A page's props as the browser receives them.
     *
     * @return array<string, mixed>
     */
    private function props(TestResponse $page): array
    {
        $props = $page->viewData('page')['props'];

        return json_decode((string) json_encode($props, JSON_THROW_ON_ERROR), JSON_THROW_ON_ERROR);
    }
}
