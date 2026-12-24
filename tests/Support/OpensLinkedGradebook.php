<?php

namespace Tests\Support;

use App\Enums\Assessment\ItemKind;
use App\Enums\EnrolmentStatus;
use App\Models\AcademicSession;
use App\Models\AssessmentItem;
use App\Models\Assignment;
use App\Models\Enrolment;
use App\Models\Examination;
use App\Models\Gradebook;
use App\Models\Offering;
use App\Models\QuestionBank;
use App\Models\User;
use App\Services\Assessment\ComponentPresets;
use Illuminate\Support\Facades\DB;

/**
 * The gradebook a linked course runs on, opened at the doors that open it.
 *
 * `ComponentPresets` is the institutional shape: the exam component may not fall below its floor and no
 * coursework component may rise above its cap, so a book that totals 100% always carries an examination item
 * beside its assignment, attendance, manual and continuous ones. Each of those is then reached through its own
 * desk — the assignment item and its settings, the question and the sitting scheduled onto the exam item — so
 * the marks the register later reads are the ones these doors accepted.
 */
trait OpensLinkedGradebook
{
    use BuildsAdmissionSets, BuildsCbtPaper;

    /** The choice the authored question accepts, which the candidate hands back as their answer. */
    private const ANSWER = 'Data link';

    /**
     * The placed roster, the weighted book, the opened assignment and the scheduled paper.
     *
     * @return object{assignment: Assignment, paper: Examination}
     */
    private function openedLinkedBook(Offering $offering, User $teacher, User $officer): object
    {
        $this->placeLinkedRoster($offering, $officer);
        $this->setupLinkedBook($offering, $teacher);

        return (object) [
            'assignment' => $this->openLinkedAssignment($offering, $teacher),
            'paper' => $this->authorLinkedPaper($offering, $teacher),
        ];
    }

    /** The five institutional components at their own weights, which is the book the desk offers. */
    private function setupLinkedBook(Offering $offering, User $teacher): void
    {
        $this->signedIn($teacher)->post("/lecturer/gradebook/$offering->id/setup", [
            'components' => array_map(
                fn (array $row): array => ['key' => $row['key'], 'weight' => $row['weight']],
                ComponentPresets::all(),
            ),
        ])->assertSessionHasNoErrors();
    }

    /** The assignment the coursework component is worked through: an item on the desk, then its settings. */
    private function openLinkedAssignment(Offering $offering, User $teacher): Assignment
    {
        $this->signedIn($teacher)->post("/lecturer/courses/$offering->id/assignments/items", [
            'title' => 'Problem set one',
            'maximum' => '10',
        ])->assertSessionHasNoErrors();
        $item = $this->bookItem($offering, ItemKind::Assignment);
        $this->signedIn($teacher)->post("/assessment-items/$item->id/assignment", $this->assignmentShape())
            ->assertSessionHasNoErrors();

        return Assignment::where('item_id', $item->id)->sole();
    }

    /**
     * The final paper the examination component carries: one authored question, scheduled onto the exam item.
     * The offering is read again first, since the preparation door recorded the plan it teaches after the
     * fixture loaded the row.
     */
    private function authorLinkedPaper(Offering $offering, User $teacher): Examination
    {
        $course = $offering->refresh()->curriculumCourse->course_id;
        $this->signedIn($teacher)->post('/lecturer/cbt/questions', [
            'course' => $course,
            'topic' => 'Final paper',
            'kind' => 'mcq',
            'prompt' => 'Which layer does a switch work at?',
            'options' => [self::ANSWER, 'Transport'],
            'accepted' => self::ANSWER,
        ])->assertSessionHasNoErrors();
        $item = $this->bookItem($offering, ItemKind::Exam);
        $this->signedIn($teacher)->post('/lecturer/cbt/examinations', $this->bankedSitting(
            $item->id,
            [QuestionBank::sole()->id],
            $item->title,
        ))->assertSessionHasNoErrors();

        return Examination::sole();
    }

    /**
     * The accepted official placement and the pinned grade scale the desk demands of every registered learner
     * before it will set a gradebook. The placement is the registrar's record rather than the gradebook's, so it
     * is applied here the way `BuildsAdmissionSets` applies it; the scale is saved through the admin desk,
     * because that is the door that decides which scale a result is graded against.
     */
    private function placeLinkedRoster(Offering $offering, User $officer): void
    {
        $set = $this->admissionSet('LINKED-2026', 'Linked intake');
        $session = AcademicSession::find(
            DB::table('semesters')->where('id', $offering->semester_id)->value('session_id'),
        );
        $this->signedIn($officer)->put('/admin/grade-boundaries', [
            'session' => $session->id,
            'boundaries' => ComponentPresets::boundaries(),
        ])->assertSessionHasNoErrors();
        $learners = Enrolment::where('offering_id', $offering->id)
            ->where('status', EnrolmentStatus::Registered->value)->orderBy('id')->get();

        foreach ($learners as $position => $enrolment) {
            $this->placeInSet($enrolment, $set, $officer, $position + 1, null, $position === 0 ? $session : null);
        }
    }

    /** The settings the assignment desk's own creation form submits. */
    private function assignmentShape(): array
    {
        return [
            'instructions' => 'Answer every question in the problem set.',
            'opens_at' => now()->subDay()->format('Y-m-d H:i:s'),
            'due_at' => now()->addDay()->format('Y-m-d H:i:s'),
            'closes_at' => now()->addDays(2)->format('Y-m-d H:i:s'),
            'formats' => ['txt'],
            'max_bytes' => 1048576,
        ];
    }

    private function bookItem(Offering $offering, ItemKind $kind): AssessmentItem
    {
        return AssessmentItem::where('gradebook_id', $this->bookId($offering))
            ->where('kind', $kind->value)->sole();
    }

    private function bookId(Offering $offering): string
    {
        return (string) Gradebook::where('offering_id', $offering->id)->value('id');
    }

    private function signedIn(User $user): static
    {
        return $this->actingAs($user)->withSession(['security.mfa_user' => $user->id]);
    }
}
