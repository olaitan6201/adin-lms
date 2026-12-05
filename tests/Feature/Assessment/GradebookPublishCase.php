<?php

namespace Tests\Feature\Assessment;

use App\Http\Requests\Admin\PublishGradebookResultsRequest;
use App\Models\AssessmentItem;
use App\Models\Enrolment;
use App\Models\Grade;
use App\Models\Gradebook;
use App\Models\GradebookPublication;
use App\Models\GradingPolicy;
use App\Models\Offering;
use App\Models\Student;
use App\Models\User;
use App\Services\Assessment\PublishGradebookResults;

/**
 * Shared sheet building for the desk publish flow: marks and computations go through the same
 * HTTP endpoints the marker and officer use, so the fixture exercises the real workflow.
 */
abstract class GradebookPublishCase extends AssessmentCase
{
    protected function publish(): GradebookPublication
    {
        return app(PublishGradebookResults::class)->run($this->book(), $this->officer);
    }

    protected function markAndCompute(?Enrolment $enrolment = null): Enrolment
    {
        $enrolment ??= Enrolment::factory()->create([
            'offering_id' => $this->offering->id,
            'student_id' => Student::factory()->create(),
        ]);
        $this->placeInSet($enrolment, $this->set, $this->officer);
        $this->as($this->marker)->post($this->scorePath(), [
            'enrolment' => $enrolment->id, 'points' => '7', 'reason' => 'Verified answer',
        ])->assertRedirect();
        $this->as($this->marker)->post($this->computePath($enrolment->id))->assertRedirect();

        return $enrolment;
    }

    protected function approve(string $enrolment, ?string $gradeId = null): void
    {
        $gradeId ??= $this->gradeFor($enrolment)->id;
        $this->as($this->officer)->post("/grades/{$gradeId}/review", [
            'decision' => 'approve', 'reason' => 'Checked',
        ])->assertRedirect();
    }

    protected function gradeFor(Enrolment|string $enrolment): Grade
    {
        $id = $enrolment instanceof Enrolment ? $enrolment->id : $enrolment;

        return Grade::where('enrolment_id', $id)->latest('revision')->firstOrFail();
    }

    protected function sheetFor(Enrolment $enrolment): string
    {
        return '/grades/'.$this->gradeFor($enrolment)->id.'/sheet';
    }

    protected function scorePath(): string
    {
        return '/assessment-items/'.$this->item()->id.'/score';
    }

    protected function computePath(string $enrolment): string
    {
        return "/gradebooks/{$this->book()->id}/compute/{$enrolment}";
    }

    protected function book(): Gradebook
    {
        return Gradebook::where('offering_id', $this->offering->id)->sole();
    }

    protected function item(): AssessmentItem
    {
        return AssessmentItem::sole();
    }

    protected function emptyBook(): Gradebook
    {
        $policy = GradingPolicy::forceCreate([
            'name' => 'Empty '.uniqid(),
            'version' => 1,
            'rounding_rule' => 'half_up',
        ]);

        return Gradebook::forceCreate([
            'offering_id' => Offering::factory()->create()->id,
            'policy_id' => $policy->id,
        ]);
    }

    protected function publishRequest(User $user): PublishGradebookResultsRequest
    {
        $request = PublishGradebookResultsRequest::create('/admin/gradebook/publish', 'POST', [
            'offering' => $this->offering->id,
        ]);
        $request->setUserResolver(fn () => $user);

        return $request;
    }
}
