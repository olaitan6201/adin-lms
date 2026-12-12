<?php

namespace Tests\Feature\Student;

use App\Enums\Assessment\AssessmentEvent;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Symfony\Component\Process\Process;
use Tests\Feature\Insights\AssessmentFixture;

/**
 * The learner's aggregate result sheet: released rows as a private attachment, one trail entry per
 * revision, nothing unreleased in the bytes, and a refusal where there is nothing to release.
 */
final class ResultSheetTest extends StudentOverviewCase
{
    use AssessmentFixture;

    public function test_the_sheet_is_for_learners_only_and_never_served_from_a_cache(): void
    {
        $this->get(route('student.results.sheet'))->assertRedirect(route('login'));

        foreach (['lecturer', 'officer'] as $login) {
            $this->loginAs($login);
            $this->get(route('student.results.sheet'))->assertForbidden();
        }

        $plain = User::factory()->create();
        $this->actingAs($plain)->withSession(['security.mfa_user' => $plain->id]);
        $this->get(route('student.results.sheet'))->assertForbidden();
    }

    public function test_a_released_record_downloads_as_a_private_attachment_with_its_released_figures(): void
    {
        $this->travelTo(self::NOON);
        $ada = $this->loginAs('ada');
        $this->assessmentFixture($ada);
        $this->freezeArms(DB::table('grades')->where('revision', 1)->sole());
        $this->releaseCourse($ada, $this->offeringId('DEMO-CSC102-2026-1'), '61');

        $document = $this->sheet()->assertOk()
            ->assertDownload('result-sheet-'.$ada->student->id.'.pdf')
            ->assertHeader('Content-Type', 'application/pdf');
        $this->assertTrue($document->headers->hasCacheControlDirective('no-store'));
        $text = $this->text($document);

        foreach ([
            'Ada Demo', 'DEMO/26/ADA', '2026/2027 First Semester', 'Units registered: 6',
            'DEMO-CSC101', 'Introduction to Computing', 'DEMO-CSC102', 'Programming Fundamentals',
        ] as $printed) {
            $this->assertStringContainsString($printed, $text);
        }

        $this->assertSame(2, substr_count($text, 'PASS'));
        $this->assertStringContainsString('20 12 18 45 PASS', $text);
        $this->assertStringContainsString('— — — 61 PASS', $text);
    }

    public function test_the_export_leaves_one_trail_entry_for_every_released_revision(): void
    {
        $this->travelTo(self::NOON);
        $ada = $this->loginAs('ada');
        $this->assessmentFixture($ada);
        $this->releaseCourse($ada, $this->offeringId('DEMO-CSC102-2026-1'), '61');
        $released = $this->releasedIds($ada->id);
        $this->sheet()->assertOk();

        $this->assertCount(2, $released);
        $entries = DB::table('audit_logs')->where('action', AssessmentEvent::GradeExported->value)->get(['subject_key', 'actor_id']);
        $expected = collect($released)->map(fn (string $id): string => 'grades:'.$id)->sort()->values()->all();

        $this->assertSame($ada->id, $entries->unique('actor_id')->sole()->actor_id);
        $this->assertSame($expected, $entries->pluck('subject_key')->sort()->values()->all());
    }

    public function test_a_revision_that_has_not_been_published_never_reaches_the_document(): void
    {
        $this->travelTo(self::NOON);
        $ada = $this->loginAs('ada');
        $this->assessmentFixture($ada);
        $text = $this->text($this->sheet()->assertOk());

        $this->assertStringContainsString('45', $text);
        foreach (['UNRELEASED', 'NOT-MODERATED', '97', '98'] as $hidden) {
            $this->assertStringNotContainsString($hidden, $text);
        }

        $second = DB::table('grades')->where('revision', 2)->sole();
        DB::table('grades')->where('id', $second->id)->update(['moderation_status' => 'approved',
            'approved_by' => $ada->id, 'approved_at' => now(), 'published_at' => now()]);
        $released = $this->text($this->sheet()->assertOk());

        $this->assertStringContainsString('97', $released);
        $this->assertStringNotContainsString('45', $released);
        $this->assertStringNotContainsString('NOT-MODERATED', $released);
    }

    public function test_a_learner_with_nothing_released_is_refused_rather_than_handed_an_empty_sheet(): void
    {
        $this->travelTo(self::NOON);
        $ada = $this->loginAs('ada');
        $this->sheet()->assertNotFound();
        $this->assessmentFixture($ada);
        DB::table('grades')->update(['published_at' => null]);
        $refused = $this->sheet()->assertNotFound();

        $this->assertStringNotContainsString('%PDF', $refused->getContent());
        $this->assertDatabaseMissing('audit_logs', ['action' => AssessmentEvent::GradeExported->value]);
    }

    public function test_the_sheet_never_carries_another_learners_record(): void
    {
        $this->travelTo(self::NOON);
        $this->assessmentFixture($this->loginAs('ada'));
        $tunde = $this->loginAs('tunde');
        $this->releaseCourse($tunde, $this->offeringId('DEMO-CSC101-2026-1'), '72');
        $text = $this->text($this->sheet()->assertOk());

        $this->assertStringContainsString('Tunde Demo', $text);
        $this->assertStringContainsString('DEMO/26/TUNDE', $text);
        $this->assertSame(1, substr_count($text, 'PASS'));

        foreach (['Ada Demo', 'DEMO/26/ADA', 'DEMO-ADA', '45'] as $other) {
            $this->assertStringNotContainsString($other, $text);
        }
    }

    private function sheet(): TestResponse
    {
        return $this->get(route('student.results.sheet'));
    }

    /** The document's own words, with the run-together spacing a table leaves behind collapsed. */
    private function text(TestResponse $document): string
    {
        $extract = new Process(['pdftotext', '-layout', '-', '-']);
        $extract->setInput($document->getContent())->mustRun();

        return preg_replace('/\s+/u', ' ', $extract->getOutput()) ?? '';
    }

    /** A second released course, so the sheet has to carry more than one row. */
    private function releaseCourse(User $learner, string $offering, string $total): void
    {
        $this->record('grades', [
            'policy_id' => DB::table('gradebooks')->value('policy_id'),
            'enrolment_id' => $this->enrolmentId($learner, $offering),
            'revision' => 1, 'total_percent' => $total, 'grade' => 'PASS', 'moderation_status' => 'approved',
            'approved_by' => $learner->id, 'approved_at' => now()->subHour(), 'published_at' => now()->subHour(),
        ]);
    }

    /**
     * The published revisions this learner owns, read off the registers rather than through the service
     * under test, so the trail is checked against an independent expectation.
     *
     * @return list<string>
     */
    private function releasedIds(string $learner): array
    {
        return DB::table('grades as g')
            ->join('enrolments as e', 'e.id', '=', 'g.enrolment_id')
            ->join('students as s', 's.id', '=', 'e.student_id')
            ->where('s.user_id', $learner)
            ->where('g.moderation_status', 'approved')
            ->whereNotNull('g.approved_at')->whereNotNull('g.approved_by')
            ->where('g.published_at', '<=', now())
            ->orderBy('g.published_at')->pluck('g.id')->all();
    }

    /** An examination, a manual paper and a tutorial frozen behind the published revision. */
    private function freezeArms(object $published): void
    {
        $exam = (string) DB::table('assessment_scores')->where('revision', 1)->value('id');
        $arms = [$exam => [40, 100]];

        foreach ([['Midterm paper', 'manual', 20, 30, 50], ['Tutorial 1', 'assignment', 8, 25, 10]] as $arm) {
            [$title, $kind, $points, $weight, $maximum] = $arm;
            $item = $this->record('assessment_items', ['gradebook_id' => DB::table('gradebooks')->value('id'),
                'title' => $title, 'kind' => $kind, 'weight_percent' => $weight, 'maximum_score' => $maximum]);
            $score = $this->record('assessment_scores', ['item_id' => $item, 'enrolment_id' => $published->enrolment_id,
                'revision' => 1, 'points' => $points, 'reason' => 'Fixture', 'changed_at' => now(), 'released_at' => now()]);
            $arms[$score] = [$weight, $maximum];
        }

        foreach ($arms as $score => [$weight, $maximum]) {
            $this->record('grade_inputs', ['grade_id' => $published->id, 'score_id' => $score,
                'applied_weight' => $weight, 'maximum_score' => $maximum]);
        }
    }
}
