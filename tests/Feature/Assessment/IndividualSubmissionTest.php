<?php

namespace Tests\Feature\Assessment;

use App\Models\AssessmentItem;
use App\Models\AssessmentScore;
use App\Models\Assignment;
use App\Models\AssignmentReference;
use App\Models\Enrolment;
use App\Models\SubmissionVersion;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Page;

class IndividualSubmissionTest extends AssessmentCase
{
    public function test_marker_sees_pending_on_time_and_late_while_each_learner_only_sees_their_own_receipt(): void
    {
        $this->setupItems(['assignment']);
        $item = AssessmentItem::sole();
        $this->post("/assessment-items/$item->id/assignment", [
            'instructions' => 'Explain your method', 'opens_at' => now()->subDay(), 'due_at' => now()->addHour(),
            'closes_at' => now()->addDay(), 'formats' => ['txt'], 'max_bytes' => 128, 'allow_late' => 1,
            'late_penalty' => 10,
        ])->assertSessionHasNoErrors();
        $late = Enrolment::factory()->create(['offering_id' => $this->offering->id]);
        $pending = Enrolment::factory()->create(['offering_id' => $this->offering->id]);
        $url = '/assignments/'.Assignment::sole()->id;
        $this->as($this->member->student->user)->post($url, ['body' => 'Submitted first'])->assertRedirect();
        $this->travel(2)->hours();
        $this->as($late->student->user)->post($url, ['body' => 'Submitted later'])->assertRedirect();
        $this->as($this->marker)->get($url)->assertInertia(fn (Page $page) => $page
            ->where('pending.0', $pending->student->matric_number)->has('pending', 1)
            ->has('rows', 2)->where('rows.0.late', true)->where('rows.1.late', false));
        $this->as($late->student->user)->get($url)->assertInertia(fn (Page $page) => $page
            ->has('rows', 1)->where('rows.0.body', 'Submitted later')->has('pending', 0));
    }

    public function test_a_learner_receives_no_receipt_when_the_assignment_does_not_issue_one(): void
    {
        $this->setupItems(['assignment']);
        $item = AssessmentItem::sole();
        $this->post("/assessment-items/$item->id/assignment", [
            'instructions' => 'Explain your method', 'opens_at' => now()->subHour(), 'due_at' => now()->addHour(),
            'closes_at' => now()->addDay(), 'formats' => ['txt'], 'max_bytes' => 128, 'issue_receipt' => 0,
        ])->assertSessionHasNoErrors();
        $url = '/assignments/'.Assignment::sole()->id;

        $this->as($this->member->student->user)->post($url, ['body' => 'No receipt'])->assertRedirect();
        $this->assertNull(SubmissionVersion::sole()->receipt);
        $this->as($this->member->student->user)->get($url)->assertInertia(fn (Page $page) => $page
            ->has('rows', 1)->where('rows.0.receipt', null));
    }

    public function test_learners_see_the_rubric_after_submitting_when_it_is_hidden_before(): void
    {
        $this->setupItems(['assignment']);
        $item = AssessmentItem::sole();
        $this->post("/assessment-items/$item->id/assignment", [
            'instructions' => 'Explain your method', 'opens_at' => now()->subHour(), 'due_at' => now()->addHour(),
            'closes_at' => now()->addDay(), 'formats' => ['txt'], 'max_bytes' => 128,
            'rubric' => 'Use evidence',
            'show_rubric_before_submission' => 0,
        ])->assertSessionHasNoErrors();
        $url = '/assignments/'.Assignment::sole()->id;

        $this->as($this->member->student->user)->get($url)
            ->assertInertia(fn (Page $page) => $page->where('rubric', null));
        $this->as($this->member->student->user)->post($url, ['body' => 'First attempt'])->assertRedirect();
        $this->as($this->member->student->user)->get($url)
            ->assertInertia(fn (Page $page) => $page->where('rubric.guide', 'Use evidence'));
    }

    public function test_learner_downloads_stop_at_references_and_their_own_scripts(): void
    {
        Storage::fake('academic');
        $this->setupItems(['assignment']);
        $item = AssessmentItem::firstOrFail();
        $this->post("/assessment-items/$item->id/assignment", [
            'instructions' => 'Write a sentence',
            'opens_at' => now()->subHour(),
            'due_at' => now()->addHour(),
            'closes_at' => now()->addDay(),
            'formats' => ['txt'],
            'max_bytes' => 64,
            'reference' => UploadedFile::fake()->createWithContent('guide.txt', 'Short guide'),
        ])->assertRedirect();
        $assignment = Assignment::firstOrFail();
        $url = "/assignments/$assignment->id";
        $ref = AssignmentReference::firstOrFail()->file_id;
        $outside = Enrolment::factory()->create();
        $this->as($outside->student->user)->get("$url/files/$ref")->assertNotFound();
        $this->as($this->member->student->user)->get("$url/files/$ref")->assertDownload('guide.txt');
        $this->postJson($url, ['body' => str_repeat('x', 65)])->assertUnprocessable();
        $this->post($url, ['body' => 'First attempt'])->assertRedirect();
        $this->post($url, ['body' => 'Override first attempt'])->assertConflict();
        $version = SubmissionVersion::firstOrFail();
        $mark = "/submission-versions/$version->id/marks";
        $this->as($this->marker)->post($mark, [
            'points' => '10',
            'reason' => 'Marked script',
            'release' => 1,
            'script' => UploadedFile::fake()->createWithContent('private.txt', 'Marker comments'),
        ])->assertRedirect();
        $marked = AssessmentScore::firstOrFail()->marked_file_id;
        // A returned script belongs to the recipient it was marked against: a classmate registered on the same
        // offering never sees it, and the recipient does once it is released.
        $classmate = Enrolment::factory()->create(['offering_id' => $this->offering->id]);
        $this->as($classmate->student->user)->get("$url/files/$marked")->assertNotFound();
        $this->as($this->member->student->user)->get("$url/files/$marked")->assertDownload('private.txt');
        $this->as($this->marker)->get("$url/files/$marked")->assertDownload('private.txt');
        $this->as($this->marker)->post($mark, ['points' => '9', 'reason' => 'Correction'])
            ->assertConflict();
        $this->assertDatabaseCount('assessment_scores', 1);
        $this->member->forceFill(['status' => 'withdrawn'])->save();
        $this->as($this->member->student->user)->get("$url/files/$marked")->assertNotFound();
    }

    public function test_a_hand_in_carries_its_note_to_the_marker_without_touching_the_answer(): void
    {
        Storage::fake('academic');
        $this->setupItems(['assignment']);
        $item = AssessmentItem::sole();
        $this->post("/assessment-items/$item->id/assignment", [
            'instructions' => 'Explain your method', 'opens_at' => now()->subHour(), 'due_at' => now()->addHour(),
            'closes_at' => now()->addDay(), 'formats' => ['txt'], 'max_bytes' => 128,
        ])->assertSessionHasNoErrors();
        $url = '/assignments/'.Assignment::sole()->id;
        $learner = $this->member->student->user;

        $this->as($learner)->post($url, [
            'script' => UploadedFile::fake()->createWithContent('answer.txt', 'Typed answer in a file'),
            'note' => 'The scan of page two is faint.',
        ])->assertRedirect();
        $version = SubmissionVersion::sole();
        $this->assertNull($version->body, 'A note is not an answer, so it never borrows the answer columns.');
        $this->assertSame('The scan of page two is faint.', $version->note);
        $this->as($this->marker)->get($url)->assertInertia(fn (Page $page) => $page
            ->has('rows', 1)->where('rows.0.note', 'The scan of page two is faint.')->where('rows.0.body', null));
        $this->as($learner)->get($url)
            ->assertInertia(fn (Page $page) => $page->has('rows', 1)->where('rows.0.note', 'The scan of page two is faint.'));

        $other = Enrolment::factory()->create(['offering_id' => $this->offering->id]);
        $this->as($other->student->user)->post($url, ['body' => 'Too long to keep', 'note' => str_repeat('n', 2001)])
            ->assertSessionHasErrors('note');
        $this->assertDatabaseCount('submission_versions', 1);
        $this->as($other->student->user)->post($url, ['body' => 'Written without a note'])->assertRedirect();
        $this->assertDatabaseHas('submission_versions', ['body' => 'Written without a note', 'note' => null]);
    }
}
