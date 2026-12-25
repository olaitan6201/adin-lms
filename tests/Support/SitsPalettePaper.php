<?php

namespace Tests\Support;

use App\Enums\Assessment\QuestionKind;
use App\Models\AttemptQuestion;
use App\Models\Enrolment;
use App\Models\Examination;
use App\Models\ExaminationAttempt;
use App\Models\User;

/**
 * Sitting the palette: a candidate takes their seat, reads the paper the desk handed them, answers it in full and
 * hands it in; a marker then has the award set that script needs.
 *
 * Every claim about a served paper, a submitted script or a marked award in the delivery, reload and release
 * matrices is reached through these doors, so a kind that cannot be answered or a row a marker cannot award
 * fails here rather than in three files. The candidate is seated without a full-screen attestation, which is
 * what a sitting that asks nothing of the browser accepts.
 *
 * Use alongside {@see AuthorsPromptKinds}, which files the questions being sat, and inside a class that extends
 * Tests\Feature\Assessment\AssessmentCase.
 */
trait SitsPalettePaper
{
    /**
     * Hand `$learner` their own seat at this sitting and return the attempt the server opened for them.
     *
     * Every candidate of a shuffled sitting arrives through here, so a paper is always read from the attempt the
     * candidate was actually given rather than from whichever row a query happens to return first.
     */
    private function seatAt(Enrolment $learner, Examination $exam): ExaminationAttempt
    {
        $this->as($learner->student->user)->post("/examinations/{$exam->id}/start")->assertRedirect();

        return ExaminationAttempt::where('enrolment_id', $learner->id)->sole();
    }

    /**
     * The paper as one candidate's browser is handed it: the question rows in the order they are read.
     *
     * @return list<array<string, mixed>>
     */
    private function servedPaper(User $user, ExaminationAttempt $attempt): array
    {
        return $this->as($user)
            ->get("/attempts/{$attempt->id}")
            ->assertOk()
            ->viewData('page')['props']['questions'];
    }

    /**
     * Answer all eight questions the way a full-mark script would and hand the paper in, leaving the actor signed
     * in as that candidate.
     */
    private function answerThePaper(ExaminationAttempt $attempt): void
    {
        $pairs = $this->paletteVersion('Pairs')->marking_key['matching']['pairs'];
        $desk = "/attempts/{$attempt->id}";

        foreach ($this->servedPaper($attempt->enrolment->student->user, $attempt) as $question) {
            $this->putJson("$desk/answers/{$question['id']}", [
                'revision' => 0,
                'answer' => $this->paletteAnswer($question['kind'], $pairs),
            ])->assertOk()->assertJsonPath('revision', 1);
        }

        $this->post("$desk/finish")->assertRedirect();
    }

    /**
     * The answer a kind's own control sends for one palette question.
     *
     * @param  array<string, string>  $pairs  left id => right id, read from the authored marking key.
     * @return string|array<string, string>
     */
    private function paletteAnswer(string $kind, array $pairs): string|array
    {
        return match (QuestionKind::from($kind)) {
            QuestionKind::MultipleChoice => '2',
            QuestionKind::TrueFalse => 'True',
            QuestionKind::GapFill => ['a' => 'one hundred degrees', 'b' => 'zero degrees'],
            QuestionKind::Matching => $pairs,
            default => 'Written out in the candidate’s own words.',
        };
    }

    /** The body the desk posts when it records awards, before a test moves one field. */
    private function marking(array $changes = []): array
    {
        return array_merge([
            'base_revision' => 0,
            'reason' => 'Marked against the guides',
        ], $changes);
    }

    /**
     * One award per question a person has to read, keyed the way the marking desk wants it back.
     *
     * @return array<string, string>
     */
    private function handMarkedAwards(ExaminationAttempt $attempt, string $mark = '2'): array
    {
        return AttemptQuestion::with('version')->where('attempt_id', $attempt->id)->get()
            ->reject(fn (AttemptQuestion $question): bool => $question->version->kind->isObjective())
            ->mapWithKeys(fn (AttemptQuestion $question): array => [$question->id => $mark])
            ->all();
    }
}
