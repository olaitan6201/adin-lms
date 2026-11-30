<?php

namespace Tests\Feature\Assessment;

use App\Models\AuditLog;
use App\Models\Enrolment;
use App\Models\GradebookPublication;
use App\Models\Student;
use App\Services\Assessment\PublishGradebookResults;
use Symfony\Component\HttpKernel\Exception\HttpException;

class GradebookPublishTest extends GradebookPublishCase
{
    public function test_publishing_versions_the_batch_and_opens_the_learner_sheet(): void
    {
        $this->setupItems(['manual']);
        $this->markAndCompute($this->member);
        $second = $this->markAndCompute();
        $this->approve($this->member->id);
        $this->approve($second->id);
        $this->as($second->student->user)->get($this->sheetFor($second))->assertNotFound();
        $this->assertSame(0, GradebookPublication::count());

        $publication = $this->publish();

        $this->assertSame(1, $publication->version);
        $this->assertSame($this->officer->id, $publication->released_by);
        $this->assertSame(2, $publication->results);
        $this->assertSame([$this->member->id, $second->id], array_column($publication->snapshot, 'enrolment'));
        $this->assertSame(1, $publication->snapshot[0]['revision']);
        $this->assertNotNull($this->gradeFor($this->member)->refresh()->published_at);
        $this->assertNotNull($this->gradeFor($second)->refresh()->published_at);
        $logs = AuditLog::where('action', 'grade.publish')->get()->keyBy('subject_key');
        $this->assertSame(3, $logs->count());
        $secondGrade = $this->gradeFor($second);
        $this->assertSame($this->officer->id, $logs['grades:'.$secondGrade->id]->actor_id);
        $this->assertSame(1, $logs['grades:'.$secondGrade->id]->details['publication']);
        $this->assertSame($this->book()->id, $logs['gradebook_publications:'.$publication->id]->details['gradebook']);
        $this->assertSame(2, $logs['gradebook_publications:'.$publication->id]->details['results']);
        $this->as($this->member->student->user)->get($this->sheetFor($this->member))->assertOk();
        $this->as($second->student->user)->get($this->sheetFor($second))->assertOk();
    }

    public function test_a_sheet_with_unapproved_or_uncomputed_results_cannot_publish(): void
    {
        $this->setupItems(['manual']);
        $this->markAndCompute($this->member);
        $this->markAndCompute();
        $this->approve($this->member->id);
        Enrolment::factory()->create([
            'offering_id' => $this->offering->id,
            'student_id' => Student::factory()->create(),
        ]);

        try {
            $this->publish();
            $this->fail('An unmoderated sheet must not publish.');
        } catch (HttpException $error) {
            $this->assertSame(422, $error->getStatusCode());
            $this->assertSame('2 of 3 results are not approved for release. Moderate them first.', $error->getMessage());
        }
        $this->assertSame(0, GradebookPublication::count());
        $this->assertNull($this->gradeFor($this->member)->refresh()->published_at);
    }

    public function test_an_empty_gradebook_cannot_publish(): void
    {
        $book = $this->emptyBook();
        $service = app(PublishGradebookResults::class);

        try {
            $service->run($book, $this->officer);
            $this->fail('An empty gradebook must not publish.');
        } catch (HttpException $error) {
            $this->assertSame(422, $error->getStatusCode());
            $this->assertSame('There is no registered learner on this gradebook yet.', $error->getMessage());
        }
        $this->assertSame(0, GradebookPublication::count());
    }

    public function test_republishing_a_fully_released_sheet_is_a_defined_conflict(): void
    {
        $this->setupItems(['manual']);
        $this->markAndCompute($this->member);
        $this->approve($this->member->id);
        $this->publish();

        try {
            $this->publish();
            $this->fail('A released sheet must not republish without a new revision.');
        } catch (HttpException $error) {
            $this->assertSame(409, $error->getStatusCode());
            $this->assertSame('Every approved result is already released.', $error->getMessage());
        }
        $this->assertSame(1, GradebookPublication::count());
    }

    public function test_a_republish_after_a_correction_versions_only_the_new_revision(): void
    {
        $this->setupItems(['manual']);
        $this->markAndCompute($this->member);
        $this->approve($this->member->id);
        $this->publish();
        $this->as($this->marker)->post($this->scorePath(), [
            'enrolment' => $this->member->id, 'points' => '4', 'reason' => 'Recounted script',
        ])->assertRedirect();
        $this->as($this->marker)->post($this->computePath($this->member->id))->assertRedirect();
        $revision = $this->gradeFor($this->member);
        $this->assertSame(2, $revision->revision);
        $this->approve($this->member->id, $revision->id);

        $publication = $this->publish();

        $this->assertSame(2, $publication->version);
        $this->assertSame(1, $publication->results);
        $this->assertSame($this->member->id, $publication->snapshot[0]['enrolment']);
        $this->assertSame(2, $publication->snapshot[0]['revision']);
        $this->assertSame($revision->grade, $publication->snapshot[0]['grade']);
        $this->assertNotNull($revision->refresh()->published_at);
        $this->assertSame(4, AuditLog::where('action', 'grade.publish')->count());
    }
}
