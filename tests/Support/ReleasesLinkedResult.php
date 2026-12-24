<?php

namespace Tests\Support;

use App\Enums\Assessment\ItemKind;
use App\Models\AssessmentItem;
use App\Models\Assignment;
use App\Models\AttemptQuestion;
use App\Models\Examination;
use App\Models\ExaminationAttempt;
use App\Models\Grade;
use App\Models\Offering;
use App\Models\Submission;
use App\Models\SubmissionVersion;
use App\Models\User;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\DB;

/**
 * The roster's released results, written through the doors that produce them.
 *
 * Every component the opened book carries is marked at its own desk — the handed-in assignment, the sat paper
 * and the figures scored at the sheet — because the sheet computes a result only for a learner whose items are
 * all marked. The examinations office then approves each result, and the release runs from the gradebook desk,
 * which is the door that writes `published_at`: the one column every learner results surface reads. The release
 * refuses a sheet holding any unapproved learner, so every registered enrolment goes through it, and a learner
 * the feed never bound is linked to an account by `roster:link` first.
 */
trait ReleasesLinkedResult
{
    use OpensLinkedGradebook;

    /** @return array<string, Grade> The released results, keyed by the enrolment they belong to. */
    private function releaseResults(Offering $offering, User $teacher, User $officer): array
    {
        // Every marking door is throttled per account, and this chain walks all of them for the whole roster.
        $this->withoutMiddleware(ThrottleRequests::class);
        $book = $this->openedLinkedBook($offering, $teacher, $officer);

        return $this->markLinkedRoster($offering, $teacher, $officer, $book->assignment, $book->paper);
    }

    /** @return array<string, Grade> The released results, keyed by the enrolment they belong to. */
    private function markLinkedRoster(
        Offering $offering,
        User $teacher,
        User $officer,
        Assignment $assignment,
        Examination $paper,
    ): array {
        $scored = $this->scoredAtSheet($offering);
        $marked = [];

        foreach ($this->linkedLearners($offering) as [$learner, $enrolment]) {
            $this->handInLinkedAssignment($learner, $teacher, $offering, $assignment, $enrolment);
            $this->sitLinkedPaper($learner, $paper, $enrolment);
            foreach ($scored as $item) {
                $this->signedIn($teacher)->post("/lecturer/gradebook/$offering->id/items/$item->id/score", [
                    'enrolment' => $enrolment,
                    'points' => '9',
                    'reason' => 'Scored at the desk.',
                ])->assertSessionHasNoErrors();
            }

            $marked[] = $enrolment;
        }

        $this->signedIn($teacher)->post("/lecturer/gradebook/$offering->id/save")->assertSessionHasNoErrors();

        return $this->approveAndPublish($teacher, $officer, $offering, $marked);
    }

    /** @return list<AssessmentItem> The components the sheet carries a figure for directly. */
    private function scoredAtSheet(Offering $offering): array
    {
        return AssessmentItem::where('gradebook_id', $this->bookId($offering))
            ->whereIn('kind', [ItemKind::Manual, ItemKind::Attendance, ItemKind::Continuous])
            ->orderBy('id')->get()->all();
    }

    private function handInLinkedAssignment(
        User $learner,
        User $teacher,
        Offering $offering,
        Assignment $assignment,
        string $enrolment,
    ): void {
        $this->signedIn($learner)->post("/assignments/$assignment->id", ['body' => 'Every part answered.'])
            ->assertSessionHasNoErrors();
        $version = $this->handedIn($assignment, $enrolment);
        $this->signedIn($teacher)->post("/lecturer/courses/$offering->id/assignments/marks/$version->id", [
            'points' => '8',
            'reason' => 'Complete and correct.',
            'release' => true,
        ])->assertSessionHasNoErrors();
    }

    /** Starting, answering and handing in the paper is what puts the examination figure on the sheet. */
    private function sitLinkedPaper(User $learner, Examination $paper, string $enrolment): void
    {
        $this->signedIn($learner)->post("/examinations/$paper->id/start")->assertRedirect();
        $attempt = ExaminationAttempt::where('exam_id', $paper->id)->where('enrolment_id', $enrolment)->sole();
        foreach (AttemptQuestion::where('attempt_id', $attempt->id)->orderBy('position')->pluck('id') as $question) {
            $this->signedIn($learner)->putJson("/attempts/$attempt->id/answers/$question", [
                'revision' => 0,
                'answer' => self::ANSWER,
            ])->assertOk();
        }

        $this->signedIn($learner)->post("/attempts/$attempt->id/finish")->assertRedirect();
    }

    private function handedIn(Assignment $assignment, string $enrolment): SubmissionVersion
    {
        $submission = Submission::where('assignment_id', $assignment->id)->where('enrolment_id', $enrolment)->sole();

        return SubmissionVersion::where('submission_id', $submission->id)->sole();
    }

    /** @param list<string> $enrolments @return array<string, Grade> */
    private function approveAndPublish(User $teacher, User $officer, Offering $offering, array $enrolments): array
    {
        $released = [];

        foreach ($enrolments as $enrolment) {
            $grade = Grade::where('enrolment_id', $enrolment)->sole();
            $this->signedIn($officer)->post("/grades/$grade->id/review", [
                'decision' => 'approve',
                'reason' => 'Checked against the script.',
            ])->assertSessionHasNoErrors();
            $released[$enrolment] = $grade;
        }

        $this->signedIn($this->releasedBy($teacher))->post("/lecturer/gradebook/$offering->id/publish")
            ->assertSessionHasNoErrors();

        return $this->releasedOnly($released);
    }

    /**
     * The release is the allocated lecturer's own door, but it answers only to an account the examinations
     * office holds, so the teacher is granted that permission before the desk runs it.
     */
    private function releasedBy(User $teacher): User
    {
        $this->artisan('authority:grant', [
            'user' => $teacher->id,
            'role' => 'examination_officer',
            'scope' => 'institution',
        ])->assertSuccessful();

        return $teacher->fresh();
    }

    /** @param array<string, Grade> $released @return array<string, Grade> */
    private function releasedOnly(array $released): array
    {
        $released = collect($released)->map(fn (Grade $grade): Grade => $grade->refresh())->all();
        foreach ($released as $grade) {
            $this->assertNotNull($grade->published_at, 'The desk release is what makes a result readable.');
        }

        return $released;
    }

    /** @return list<array{User, string}> each enrolment with the account bound to its registered learner. */
    private function linkedLearners(Offering $offering): array
    {
        $rows = DB::table('enrolments as e')->join('students as p', 'p.id', '=', 'e.student_id')
            ->where('e.offering_id', $offering->id)->where('e.status', 'registered')
            ->orderBy('p.external_student_id')->get(['e.id', 'p.user_id', 'p.external_student_id']);

        return $rows->map(function (object $row): array {
            if ($row->user_id !== null) {
                return [User::find($row->user_id), $row->id];
            }

            $account = User::factory()->create();
            $this->artisan('roster:link', ['student' => $row->external_student_id, 'user' => $account->id])
                ->assertSuccessful();

            return [$account, $row->id];
        })->all();
    }

    private function linkedEnrolment(Offering $offering, User $learner): string
    {
        return DB::table('enrolments as e')->join('students as p', 'p.id', '=', 'e.student_id')
            ->where('p.user_id', $learner->id)->where('e.offering_id', $offering->id)->value('e.id');
    }
}
