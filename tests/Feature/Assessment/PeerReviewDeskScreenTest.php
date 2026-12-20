<?php

namespace Tests\Feature\Assessment;

use App\Models\SubmissionReview;
use App\Models\SubmissionVersion;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Inertia\Testing\AssertableInertia as Page;
use Tests\Support\BuildsPeerReview;

/**
 * The review desk a learner is booked onto, read as the page they are handed: the component it renders under, the
 * private headers on a page carrying somebody else's script, the doors its own form posts through, the work and
 * its attachment as the reviewer sees them, and the record the desk keeps once the review is written. The sibling
 * suites drive the pairing and the write; none of them names this component or reads these props.
 */
final class PeerReviewDeskScreenTest extends ScoredAssignmentCase
{
    use BuildsPeerReview;

    protected function setUp(): void
    {
        parent::setUp();
        Queue::fake();
        $this->servePeerReviews();
    }

    public function test_the_desk_names_itself_and_offers_the_reviewer_the_doors_of_their_own_booking(): void
    {
        $fixture = $this->scoredAssignment();
        $this->enrolScripts($fixture['assignment'], 3);
        $this->planPeerReview($fixture['assignment']);
        $this->pairPeers($fixture['assignment']);
        $review = $this->firstBookingOn($this->newestScript($fixture['version']));
        $course = (string) DB::table('courses')->where('id', $this->courseId())->value('code');

        $this->as($review->reviewer->student->user)
            ->get("/peer-reviews/$review->id")
            ->assertOk()
            ->assertHeaderContains('Cache-Control', 'no-store')
            ->assertInertia(fn (Page $page) => $page->component('Assessments/PeerReviewDesk')
                ->where('review.id', $review->id)
                ->where('review.alias', 'Reviewer 1')
                ->where('review.title', 'Evidence essay')
                ->where('review.code', $course)
                ->where('review.state', 'assigned')
                ->where('review.stateLabel', 'Assigned')
                ->where('review.blind', true)
                ->where('review.maximum', '10')
                ->has('review.rubric.criteria', 2)
                ->where('review.write', true)
                ->where('review.review', null)
                ->where('review.submit', "/peer-reviews/$review->id")
                ->where('review.decline', "/peer-reviews/$review->id/decline"));
    }

    public function test_the_desk_reads_the_work_under_review_and_the_attachment_handed_with_it(): void
    {
        $fixture = $this->scoredAssignment();
        $assignment = $fixture['assignment'];
        $roster = $this->enrolScripts($assignment, 3);
        $this->planPeerReview($assignment);
        $this->as($this->member->student->user)->post("/assignments/$assignment->id", [
            'body' => 'My argument, with the draft attached.',
            'script' => UploadedFile::fake()->createWithContent('draft.txt', 'The draft I want read.'),
        ])->assertSessionHasNoErrors();

        $this->as($roster[1]->student->user)->post("/assignments/$assignment->id", [
            'body' => 'Work handed in for a peer to read.',
            'script' => UploadedFile::fake()->createWithContent('somewhere-else.txt', 'Another learner\'s paper.'),
        ])->assertSessionHasNoErrors();
        $this->pairPeers($assignment);

        $script = $this->newestScript($fixture['version']);
        $review = $this->firstBookingOn($script);
        $mine = (string) DB::table('submission_files')->where('version_id', $script->id)->value('file_id');
        $foreign = (string) DB::table('submission_files')
            ->where('version_id', $this->newestVersionOf($roster[1]->id)->id)
            ->value('file_id');

        $this->as($review->reviewer->student->user)
            ->get("/peer-reviews/$review->id")
            ->assertOk()
            ->assertInertia(fn (Page $page) => $page->component('Assessments/PeerReviewDesk')
                ->where('review.body', 'My argument, with the draft attached.')
                ->where('review.work', 'Anonymous submission')
                ->has('review.files', 1)
                ->where('review.files.0.id', $mine)
                ->where('review.files.0.href', "/peer-reviews/$review->id/files/$mine"));

        $this->as($review->reviewer->student->user)->get("/peer-reviews/$review->id/files/$mine")->assertDownload('draft.txt');
        $this->as($review->reviewer->student->user)->get("/peer-reviews/$review->id/files/$foreign")->assertNotFound();
    }

    public function test_a_written_review_is_kept_on_the_desk_that_wrote_it_and_closes_the_form(): void
    {
        $fixture = $this->scoredAssignment();
        $this->enrolScripts($fixture['assignment'], 3);
        $this->planPeerReview($fixture['assignment']);
        $this->pairPeers($fixture['assignment']);
        $review = $this->firstBookingOn($this->newestScript($fixture['version']));
        $reviewer = $review->reviewer->student->user;

        $this->as($reviewer)->post("/peer-reviews/$review->id", [
            'comment' => 'The claim holds; one more source would settle it.',
            'selections' => $this->selections($fixture['rubric']),
        ])->assertSessionHasNoErrors();

        $this->as($reviewer)->get("/peer-reviews/$review->id")
            ->assertOk()
            ->assertHeaderContains('Cache-Control', 'no-store')
            ->assertInertia(fn (Page $page) => $page->component('Assessments/PeerReviewDesk')
                ->where('review.state', 'submitted')
                ->where('review.stateLabel', 'Written')
                ->where('review.write', false)
                ->where('review.review.comment', 'The claim holds; one more source would settle it.')
                ->where('review.review.points', '6')
                ->has('review.review.selections', 2)
                ->whereNotNull('review.review.written'));
    }

    /** The booking a learner is sent to first for one script, which is the row the desk is opened on. */
    private function firstBookingOn(SubmissionVersion $version): SubmissionReview
    {
        return SubmissionReview::where('submission_version_id', $version->id)
            ->where('alias', 1)
            ->firstOrFail();
    }

    /** The catalogue course the offering's curriculum record points at, whose code the desk prints. */
    private function courseId(): string
    {
        return (string) DB::table('curriculum_courses')->where('id', $this->offering->curriculum_course_id)->value('course_id');
    }

    private function newestVersionOf(string $enrolment): SubmissionVersion
    {
        return SubmissionVersion::whereHas('submission', fn ($q) => $q->where('enrolment_id', $enrolment))
            ->orderByDesc('revision')
            ->firstOrFail();
    }
}
