<?php

namespace Tests\Feature\Assessment;

use App\Enums\Assessment\AssessmentEvent;
use App\Enums\Assessment\AttemptState;
use App\Enums\Assessment\IntegrityEvent;
use App\Models\AssessmentScore;
use App\Models\AttemptQuestion;
use App\Models\AuditLog;
use App\Models\ExaminationAttempt;
use Brick\Math\BigDecimal;
use Tests\Support\AuthorsPromptKinds;
use Tests\Support\BuildsStrictHall;
use Tests\Support\SitsPalettePaper;

/**
 * The script after the paper stops: what a marker is shown, and what a refused award leaves behind.
 *
 * A hand-marked kind is only worth covering once a person can actually mark it, so the same palette the delivery
 * matrix serves is answered, ended and read here. The desk refuses an incomplete script, an award above a
 * question's own maximum and a figure written onto an auto-scored row — and a refusal has to leave the script as it
 * was found, because a marker who reloads must not find half a paper graded. The hall's own account is read beside
 * it: a candidate whose paper was ended on a breach is still a script waiting for a human, and the desk lists the
 * offence that cost them their sitting.
 */
class ExamScriptReleaseMatrixTest extends AssessmentCase
{
    use AuthorsPromptKinds;
    use BuildsStrictHall;
    use SitsPalettePaper;

    /** The palette topics no server can score, so only a marker's award closes them. */
    private const HAND_MARKED = ['Brief', 'Prose', 'Code', 'Bench'];

    public function test_the_marker_reads_their_guides_and_a_refused_award_leaves_the_script_untouched(): void
    {
        $this->authorThePalette();
        $exam = $this->schedulePalette($this->paletteItem(), ['choices' => false, 'questions' => false]);
        $attempt = $this->seatAt($this->member, $exam);
        $this->answerThePaper($attempt);
        $desk = "/attempts/$attempt->id/review";

        $script = $this->page($this->marker, $desk);
        $this->assertSame(0, $script['revision']);
        $this->assertSame([], $script['history']);
        $this->assertCount(8, $script['questions']);

        $rows = collect($script['questions'])->keyBy('prompt');
        foreach (self::PALETTE as $topic => $question) {
            $row = $rows[$question['prompt']] ?? $this->fail("The marking desk never showed {$topic}.");
            $handMarked = in_array($topic, self::HAND_MARKED, true);
            $this->assertSame($handMarked, ! $row['objective'], "{$topic} was filed on the wrong side of the desk.");
            $this->assertSame('5', $row['possible']);
            $this->assertSame((string) ($question['guide'] ?? ''), $row['marking_guide'], "{$topic} reached its marker without the guide.");
            $this->assertSame(array_values($question['keywords'] ?? []), $row['marking_keywords']);
            $this->assertSame($handMarked ? null : '5', $row['awarded']);
        }

        $this->assertSame('Written out in the candidate’s own words.', $rows['Discuss the two main causes of the 1845 famine.']['answer']);
        $this->assertSame(
            "{{a}} → one hundred degrees\n{{b}} → zero degrees",
            $rows['Water boils at {{a}} and freezes at {{b}}.']['answer'],
        );
        $this->assertEqualsCanonicalizing(
            ['Paris → France', 'Berlin → Germany', 'Rome → Italy'],
            explode("\n", $rows['Put each capital under the country it belongs to.']['answer']),
            'The marker could not read the pairs the candidate matched.',
        );

        $awards = $this->handMarkedAwards($attempt);
        $half = $awards;
        unset($half[array_key_first($half)]);
        $this->as($this->marker)->post($desk, $this->marking(['awards' => $half]))
            ->assertSessionHasErrors(['awards' => 'Award every subjective question before recording a score.']);

        $overpaid = $awards;
        $first = array_key_first($overpaid);
        $overpaid[$first] = '6';
        $this->as($this->marker)->post($desk, $this->marking(['awards' => $overpaid]))
            ->assertSessionHasErrors(["awards.$first" => 'Award exceeds the question maximum.']);

        $this->as($this->marker)->post($desk, $this->marking([
            'awards' => $awards + [$this->objectiveRow($attempt) => '1'],
        ]))->assertSessionHasErrors(['awards' => 'Only subjective questions from this script may be scored.']);

        $this->as($this->marker)->post($desk, $this->marking(['awards' => $awards, 'points' => '40']))
            ->assertSessionHasErrors('points');
        $this->as($this->marker)->post($desk, $this->marking(['awards' => $awards, 'base_revision' => 3]))
            ->assertConflict();

        $this->assertSame(0, AssessmentScore::where('attempt_id', $attempt->id)->count());
        $this->assertSame(0, AuditLog::where('attempt_id', $attempt->id)->where('action', AssessmentEvent::QuestionAwards)->count());
        $this->assertSame(4, $this->awaiting($attempt), 'A refused marking left awards on the script.');

        $this->as($this->marker)->post($desk, $this->marking(['awards' => $awards]))->assertSessionHasNoErrors();

        $marked = $this->page($this->marker, $desk);
        $this->assertSame(1, $marked['revision']);
        $this->assertCount(1, $marked['history']);
        $this->assertSame(1, $marked['history'][0]['revision']);
        $this->assertSame('Marked against the guides', $marked['history'][0]['reason']);
        $this->assertSame(['5', '5', '5', '5', '2', '2', '2', '2'], array_column($marked['history'][0]['awards'], 'points'),
            'The trail shows the award, not the padding a server database keeps on its decimal column.');
        $this->assertSame([5.0, 5.0, 5.0, 5.0, 2.0, 2.0, 2.0, 2.0], array_map(
            fn (array $row): float => (float) $row['awarded'],
            $marked['questions'],
        ));
        $this->assertSame(AttemptState::Marked, $attempt->fresh()->state);
    }

    public function test_a_paper_the_hall_ended_still_waits_for_the_marker_it_never_had(): void
    {
        $this->authorThePalette();
        $exam = $this->schedulePalette($this->paletteItem(), ['choices' => false, 'questions' => false]);
        $this->conditions($exam, [
            'observe_visibility' => 1,
            'block_tab_switching' => 1,
            'prevent_copy' => 1,
            'require_fullscreen' => 0,
            'max_violations' => 2,
            'auto_submit_on_breach' => 1,
        ]);
        $this->accept($exam);
        $attempt = $this->seatAt($this->member, $exam);

        $this->breach($attempt, IntegrityEvent::PageHidden)->assertNoContent();
        $this->travel(11)->seconds();
        $this->breach($attempt, IntegrityEvent::CopyAttempt)->assertNoContent();

        $attempt->refresh();
        $this->assertSame(2, $attempt->violation_count);
        $this->assertNotNull($attempt->submitted_at);
        $this->assertNotNull($attempt->flagged_at);
        $this->assertSame(AttemptState::AwaitingReview, $attempt->state, 'The hall scored a paper it only ended.');
        $this->assertSame(0, AssessmentScore::where('attempt_id', $attempt->id)->count());

        $refusal = $this->as($this->marker)->post("/examinations/$exam->id/integrity", ['max_violations' => 5]);
        $this->assertSame('Candidates have already started.', $refusal->exception->getMessage());
        $this->assertSame(2, $exam->fresh()->lockdown()['max_violations'], 'A started sitting moved its own threshold.');

        $hall = $this->page($this->marker, "/examinations/$exam->id/integrity");
        $candidate = $hall['candidates'][0];
        $this->assertSame($attempt->id, $candidate['attempt']);
        $this->assertSame(2, $candidate['violations']);
        $this->assertTrue($candidate['flagged']);
        $this->assertTrue($candidate['accepted']);
        $this->assertSame('awaiting_review', $candidate['state']);
        $this->assertSame(['Copy or right-click attempted', 'Left the paper'], array_column($hall['signals']['data'], 'event'));
        $this->assertSame([true, true], array_column($hall['signals']['data'], 'charge'));
        $this->assertSame('Copy or right-click attempted', $candidate['ended']['through']);
        $this->assertSame(2, $candidate['ended']['limit']);

        $this->as($this->marker)->post("/attempts/$attempt->id/review", $this->marking([
            'awards' => $this->handMarkedAwards($attempt),
        ]))->assertSessionHasNoErrors();

        $score = AssessmentScore::where('attempt_id', $attempt->id)->sole();
        $this->assertSame(1, (int) $score->revision);
        $this->assertTrue(BigDecimal::of((string) $score->points)->isEqualTo('8'), 'An empty paper was graded on marks it never carried.');
        $this->assertNull($score->released_at);
        $this->assertSame(AttemptState::Marked, $attempt->fresh()->state);
    }

    /** The id of a row the auto-scorer owns, which no marker may write. */
    private function objectiveRow(ExaminationAttempt $attempt): string
    {
        return (string) AttemptQuestion::with('version')->where('attempt_id', $attempt->id)->get()
            ->first(fn (AttemptQuestion $question): bool => $question->version->kind->isObjective())
            ->id;
    }

    /** How many hand-marked rows still wait for a decision. */
    private function awaiting(ExaminationAttempt $attempt): int
    {
        return AttemptQuestion::with('version')->where('attempt_id', $attempt->id)->get()
            ->filter(fn (AttemptQuestion $question): bool => ! $question->version->kind->isObjective())
            ->filter(fn (AttemptQuestion $question): bool => $question->awarded_points === null)
            ->count();
    }
}
