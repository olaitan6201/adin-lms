<?php

namespace Tests\Feature\Assessment;

use App\Enums\Assessment\ItemKind;
use App\Models\AssessmentItem;
use App\Models\Assignment;
use App\Models\Enrolment;
use App\Models\Gradebook;
use App\Models\OriginalityMatch;
use App\Models\Submission;
use App\Models\SubmissionFile;
use App\Models\SubmissionRecipient;
use App\Models\SubmissionVersion;
use App\Services\Integrity\OriginalityCheck;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\Support\BuildsAssignmentDesk;
use ZipArchive;

/**
 * What the bundled engine concludes about one hand-in, and which scripts it was allowed to look at.
 *
 * Every case enters through the door a worker uses: the version the platform recorded, compared with the
 * versions the platform put beside it. Nothing here is asserted about a student's honesty — the report is
 * evidence a marker reads, and the tests keep it that shape.
 */
class OriginalitySimilarityTest extends AssessmentCase
{
    use BuildsAssignmentDesk;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('academic');
    }

    private const COHORT = [
        'The statement of financial position reports assets liabilities and equity at one reporting date.',
        'Depreciation spreads the cost of a non current asset across the periods that benefit from holding it.',
        'Inventory is measured at the lower of cost and net realisable value at the end of each period.',
        'A provision is recognised only when a present obligation exists as a result of a past event.',
        'Goodwill arising on acquisition is the excess of consideration transferred over identifiable net assets.',
        'The effective interest rate discounts estimated future cash receipts through the expected life.',
    ];

    private const UNRELATED = [
        'Phototropism bends a shoot toward light because auxin gathers on the shaded side of the stem.',
        'Chlorophyll absorbs red and blue wavelengths while reflecting the green ones the eye detects.',
        'Xylem vessels carry water upward while phloem translocates sugars from leaf to storage root.',
        'Stomata open when guard cells take up water and close again when that pressure falls away.',
    ];

    public function test_two_scripts_that_say_the_same_thing_are_reported_together(): void
    {
        $assignment = $this->desk();
        $first = $this->handIn($assignment, $this->paper(self::COHORT));
        $second = $this->handIn($assignment, $this->paper(array_merge(self::COHORT, [
            'A second reader may prefer quite different wording for the same closing conclusion.',
        ])));
        $report = app(OriginalityCheck::class)->run($second);

        $this->assertNotNull($report);
        $this->assertSame('checked', $report->state->value);
        $this->assertSame(1, (int) $report->findings['cohort']['members']);
        $this->assertGreaterThanOrEqual(60, (int) $report->score);
        $this->assertSame([$first->id], $report->matches->pluck('against_submission_version_id')->all());
        $this->assertSame('text', $report->matches->first()->evidence['kind']);
        $this->assertNotSame([], $report->matches->first()->evidence['phrases']);
    }

    public function test_an_unrelated_script_is_not_listed_as_a_match(): void
    {
        $assignment = $this->desk();
        $this->handIn($assignment, $this->paper(self::COHORT));
        $other = $this->handIn($assignment, $this->paper(self::UNRELATED));
        $report = app(OriginalityCheck::class)->run($other);

        $this->assertSame('checked', $report?->state->value);
        $this->assertLessThan(25, (int) $report->score);
        $this->assertSame(0, $report?->matches->count());
        $this->assertSame(0, OriginalityMatch::where('report_id', $report?->id)->count());
    }

    public function test_a_reupload_of_the_same_file_is_settled_on_its_checksum(): void
    {
        $assignment = $this->desk();
        $first = $this->handIn($assignment, $this->paper(self::COHORT));
        $second = $this->handIn($assignment, $this->paper(self::COHORT));
        $this->assertNotSame($first->id, $second->id);
        $this->assertNotSame($this->key($first), $this->key($second));
        $this->assertSame($this->checksum($first), $this->checksum($second));
        $report = app(OriginalityCheck::class)->run($second);

        $this->assertSame(100, $report?->score);
        $this->assertSame('duplicate', $report?->matches->first()->evidence['kind']);
        $this->assertSame(0, count($report?->matches->first()->evidence['phrases']));
    }

    public function test_a_recorded_fingerprint_lets_a_recheck_ignore_the_cohort_files(): void
    {
        $assignment = $this->desk();
        $first = $this->handIn($assignment, $this->paper(self::COHORT));
        $second = $this->handIn($assignment, $this->paper(self::COHORT));
        $before = app(OriginalityCheck::class)->run($second);
        $this->assertNotNull($before);
        Storage::disk('academic')->delete((string) $this->key($first));

        $again = app(OriginalityCheck::class)->run($second);

        $this->assertSame(1, (int) $again?->findings['cohort']['members']);
        $this->assertSame(100, $again?->score);
        $this->assertSame('duplicate', $again?->matches->first()->evidence['kind']);
    }

    public function test_only_the_other_hand_ins_of_this_assignment_are_compared(): void
    {
        $assignment = $this->desk(['txt']);
        $mine = $this->typed($assignment, $this->learner(), implode(' ', self::COHORT));
        $this->typed($this->desk(['txt']), $this->learner(), implode(' ', self::COHORT));
        $this->outside(implode(' ', self::COHORT));
        $report = app(OriginalityCheck::class)->run($mine);

        $this->assertSame(0, (int) $report?->findings['cohort']['members']);
        $this->assertNull($report?->score);
        $this->assertSame(0, $report?->matches->count());
        $this->assertSame('checked', $report?->state->value);
    }

    public function test_a_script_whose_wording_cannot_be_read_is_partly_checked(): void
    {
        $assignment = $this->desk(['pdf', 'docx']);
        $this->handIn($assignment, $this->paper(self::COHORT));
        $this->as($this->learner()->student->user)->post("/assignments/{$assignment->id}", [
            'script' => UploadedFile::fake()->createWithContent('scan.pdf', "%PDF-1.4\n1 0 obj\n<<>>\nendobj\n"),
        ])->assertSessionHasNoErrors();
        $report = app(OriginalityCheck::class)->run(SubmissionVersion::latest('id')->firstOrFail());

        $this->assertSame('partial', $report?->state->value);
        $this->assertSame('checksum', $report?->findings['coverage']);
        $this->assertSame('checksum', $report?->findings['files'][0]['mode']);
        $this->assertStringContainsString('checksum only', (string) $report?->findings['limitation']);
        $this->assertSame('not_offered', $report?->findings['ai_screening']);
    }

    public function test_a_match_quotes_this_scripts_own_wording_and_never_the_others(): void
    {
        $assignment = $this->desk(['txt']);
        $this->typed($assignment, $this->learner(), implode(' ', self::COHORT)
            .' A maize farmer in the shires rotates legumes to restore soil nitrogen before planting again.');
        $shared = array_slice(self::COHORT, 0, 5);
        $mine = $this->typed($assignment, $this->learner(), implode(' ', $shared));
        $report = app(OriginalityCheck::class)->run($mine);
        $phrases = $report?->matches->first()->evidence['phrases'] ?? [];

        $this->assertNotSame([], $phrases);
        $this->assertLessThanOrEqual(6, count($phrases));

        foreach ($phrases as $phrase) {
            $this->assertStringNotContainsString('legumes', (string) $phrase);
            $this->assertStringContainsString((string) $phrase, $this->normalised(implode(' ', $shared)));
        }
    }

    /** The same shape the engine puts words into: lower case, punctuation gone, one space between. */
    private function normalised(string $text): string
    {
        return trim(preg_replace('/\s+/u', ' ', preg_replace('/[^\p{L}\p{N}]+/u', ' ', mb_strtolower($text))));
    }

    /**
     * Another assignment on the course's own gradebook, which holds one row per offering.
     *
     * The first one goes through the desk writer the application uses because that also lays down the
     * grading policy; later ones only need an item to hang from.
     */
    private function desk(array $formats = ['docx']): Assignment
    {
        $item = AssessmentItem::count() === 0 ? $this->firstItem() : $this->anotherItem();
        $this->as($this->marker)->post("/assessment-items/{$item->id}/assignment", [
            'instructions' => 'Explain the measurement basis you applied.',
            'opens_at' => now()->subDay(),
            'due_at' => now()->addDay(),
            'closes_at' => now()->addDays(3),
            'formats' => $formats,
            'max_bytes' => 200000,
            'editable' => 1,
        ])->assertSessionHasNoErrors();

        return Assignment::latest('id')->firstOrFail();
    }

    private function firstItem(): AssessmentItem
    {
        $this->makeBook([['title' => 'Script 0', 'kind' => 'assignment']]);

        return AssessmentItem::firstOrFail();
    }

    private function anotherItem(): AssessmentItem
    {
        return AssessmentItem::forceCreate([
            'gradebook_id' => Gradebook::where('offering_id', $this->offering->id)->value('id'),
            'title' => 'Script '.Assignment::count(),
            'kind' => ItemKind::Assignment,
            'weight_percent' => '100',
            'maximum_score' => '20',
            'rubric' => null,
        ]);
    }

    private function learner(): Enrolment
    {
        $enrolment = Enrolment::factory()->create(['offering_id' => $this->offering->id]);
        $this->placeInSet($enrolment, $this->set, $this->officer, 1, null, $this->session);

        return $enrolment;
    }

    private function handIn(Assignment $assignment, UploadedFile $paper): SubmissionVersion
    {
        return $this->send($assignment, $this->learner(), ['script' => $paper]);
    }

    private function typed(Assignment $assignment, Enrolment $learner, string $body): SubmissionVersion
    {
        return $this->send($assignment, $learner, ['body' => $body]);
    }

    private function send(Assignment $assignment, Enrolment $learner, array $payload): SubmissionVersion
    {
        $this->as($learner->student->user)
            ->post("/assignments/{$assignment->id}", $payload)
            ->assertSessionHasNoErrors();

        return SubmissionVersion::latest('id')->firstOrFail();
    }

    /** A script handed in to another offering's assignment, written straight to the ledger. */
    private function outside(string $body): void
    {
        $foreign = $this->foreignOffering();
        $assignment = Assignment::forceCreate([
            'item_id' => $foreign->item->id,
            'instructions' => 'Explain the measurement basis you applied.',
            'opens_at' => now()->subDay(),
            'due_at' => now()->addDay(),
            'closes_at' => now()->addDays(3),
            'accepted_formats' => ['txt'],
            'max_bytes' => 200000,
            'late_policy' => ['allow' => false],
            'editable' => true,
            'group_work' => false,
        ]);
        $submission = Submission::forceCreate([
            'assignment_id' => $assignment->id,
            'enrolment_id' => $foreign->learner->id,
            'group_id' => null,
        ]);
        $version = SubmissionVersion::forceCreate([
            'submission_id' => $submission->id,
            'revision' => 1,
            'submitted_at' => now(),
            'submitted_by' => $foreign->learner->student->user_id,
            'body' => $body,
            'note' => null,
        ]);
        SubmissionRecipient::forceCreate([
            'version_id' => $version->id,
            'enrolment_id' => $foreign->learner->id,
        ]);
    }

    private function key(SubmissionVersion $version): ?string
    {
        return SubmissionFile::where('version_id', $version->id)->first()?->file?->object_key;
    }

    private function checksum(SubmissionVersion $version): string
    {
        return (string) SubmissionFile::where('version_id', $version->id)->first()?->file?->checksum;
    }

    /** @param  list<string>  $paragraphs */
    private function paper(array $paragraphs): UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'script').'.docx';
        $zip = new ZipArchive;
        $zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE);
        $body = '';

        foreach ($paragraphs as $line) {
            $body .= '<w:p><w:r><w:t>'.htmlspecialchars($line, ENT_QUOTES)."\n".'</w:t></w:r></w:p>';
        }

        $zip->addFromString('[Content_Types].xml', '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"/>');
        $zip->addFromString('word/document.xml', '<w:document><w:body>'.$body.'</w:body></w:document>');

        // A zip records when each part was written, at two-second resolution, so two builds of the same wording
        // would otherwise differ in bytes and a reupload would look like a different script.
        $stamp = mktime(9, 0, 0, 1, 1, 2026);
        $zip->setMtimeIndex(0, $stamp);
        $zip->setMtimeIndex(1, $stamp);
        $zip->close();
        $paper = UploadedFile::fake()->createWithContent('script.docx', (string) file_get_contents($path));
        unlink($path);

        return $paper;
    }
}
