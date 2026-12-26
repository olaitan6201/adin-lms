<?php

namespace Tests\Feature\Assessment;

use App\Enums\Assessment\AssessmentEvent;
use App\Models\AssessmentScore;
use App\Models\AttemptQuestion;
use App\Models\AuditLog;
use App\Models\ExaminationAttempt;
use App\Services\Assessment\DeskPoints;
use Tests\Support\AuthorsPromptKinds;
use Tests\Support\SitsPalettePaper;

/**
 * A released exam score is a published record, so it is corrected by a later revision rather than by an edit.
 *
 * The ledger's own rules are what makes this worth pinning twice: nothing refuses a mark after it was released, so
 * the only thing standing between a released figure and a quiet change is that every entry keeps its own row, the
 * desk refuses a marker working from a stale revision, and the entry the audit already wrote names the figure it
 * moved. The lecturer's sitting view is where the office reads whether the item is still awaiting approval, so the
 * same three states are read back from there rather than only from the rows.
 */
class ExamScoreReleaseTest extends AssessmentCase
{
    use AuthorsPromptKinds;
    use SitsPalettePaper;

    public function test_a_released_script_is_answered_by_a_later_revision_rather_than_an_edit(): void
    {
        $this->authorThePalette();
        $exam = $this->schedulePalette($this->paletteItem(), ['choices' => false, 'questions' => false]);
        $attempt = $this->seatAt($this->member, $exam);
        $this->answerThePaper($attempt);
        $desk = "/attempts/$attempt->id/review";
        $view = '/lecturer/cbt/examinations/'.$exam->id;
        $released = fn (): string => $this->as($this->marker)->getJson($view)->assertOk()->json('release');

        $this->as($this->marker)->post($desk, $this->marking([
            'awards' => $this->handMarkedAwards($attempt, '3'),
        ]))->assertSessionHasNoErrors();
        $this->assertSame(['revision 1: 32 held'], $this->ledger($attempt));
        $this->assertSame('Manual approval', $released());

        $this->as($this->marker)->post($desk, $this->marking(['base_revision' => 1, 'release' => 1]))
            ->assertSessionHasNoErrors();
        $this->assertSame(
            ['revision 1: 32 held', 'revision 2: 32 released'],
            $this->ledger($attempt),
            'Releasing a script rewrote the marking it released.',
        );
        $this->assertSame('Released', $released());

        $correction = $this->handMarkedAwards($attempt, '3');
        $reduced = array_key_first($correction);
        $correction[$reduced] = '0';
        $stale = $this->as($this->marker)->post($desk, $this->marking(['awards' => $correction, 'base_revision' => 1]));
        $this->assertSame('Another marker updated this script. Reload before marking.', $stale->exception->getMessage());
        $this->assertSame(['revision 1: 32 held', 'revision 2: 32 released'], $this->ledger($attempt));

        $this->as($this->marker)->post($desk, $this->marking([
            'awards' => $correction,
            'base_revision' => 2,
            'release' => 1,
        ]))->assertSessionHasNoErrors();
        $this->assertSame([
            'revision 1: 32 held',
            'revision 2: 32 released',
            'revision 3: 29 released',
        ], $this->ledger($attempt), 'A correction after release did not become its own revision.');
        $this->assertSame('Released', $released());
        $this->assertSame(0.0, (float) AttemptQuestion::find($reduced)->awarded_points);

        $newest = AuditLog::where('attempt_id', $attempt->id)->where('action', AssessmentEvent::QuestionAwards)
            ->latest('id')->firstOrFail()->details;
        $this->assertSame(3, $newest['revision']);
        $moved = collect($newest['awards'])->firstWhere('question', $reduced);
        $this->assertSame('3', DeskPoints::show((string) $moved['previous']));
        $this->assertSame('0', $moved['points']);
    }

    /**
     * The score ledger, oldest entry first, one line each: its revision, the figure it carried and whether it was
     * released. A released line that later changed would show up here as a different figure or timestamp.
     *
     * @return list<string>
     */
    private function ledger(ExaminationAttempt $attempt): array
    {
        return AssessmentScore::where('attempt_id', $attempt->id)->orderBy('revision')->get()
            ->map(fn (AssessmentScore $score): string => sprintf(
                'revision %d: %s %s',
                (int) $score->revision,
                DeskPoints::show((string) $score->points),
                $score->released_at === null ? 'held' : 'released',
            ))->all();
    }
}
