<?php

namespace Tests\Support;

use App\Enums\Assessment\ItemKind;
use App\Enums\Assessment\RoundingRule;
use App\Enums\OfferingStatus;
use App\Models\AssessmentItem;
use App\Models\Assignment;
use App\Models\CurriculumCourse;
use App\Models\Enrolment;
use App\Models\Gradebook;
use App\Models\GradingPolicy;
use App\Models\Offering;
use App\Models\Semester;
use App\Models\SubmissionVersion;

/**
 * Fixture pieces the admin assignment desk reads. Use inside a class that extends
 * Tests\Feature\Assessment\AssessmentCase, which supplies the taught offering and the two actors.
 */
trait BuildsAssignmentDesk
{
    protected function configuredAssignment(): Assignment
    {
        $this->makeBook([['title' => 'Essay', 'kind' => 'assignment']]);
        $item = AssessmentItem::firstOrFail();
        $this->as($this->marker)->post("/assessment-items/{$item->id}/assignment", [
            'instructions' => 'Answer the question.',
            'opens_at' => now()->subHour(),
            'due_at' => now()->addHour(),
            'closes_at' => now()->addDay(),
            'formats' => ['txt'],
            'max_bytes' => 1000,
        ])->assertSessionHasNoErrors();

        return Assignment::firstOrFail();
    }

    protected function submit(Assignment $assignment): SubmissionVersion
    {
        $this->as($this->member->student->user)
            ->post("/assignments/{$assignment->id}", ['body' => 'My answer.'])
            ->assertSessionHasNoErrors();

        return SubmissionVersion::sole();
    }

    /**
     * An offering nobody in the fixture teaches, with one registered learner: the desk writes against it
     * can only come from the institutional examination authority.
     *
     * @return object{item: AssessmentItem, learner: Enrolment}
     */
    protected function foreignOffering(): object
    {
        $offering = Offering::factory()->create([
            'curriculum_course_id' => CurriculumCourse::factory(),
            'semester_id' => Semester::factory()->create()->id,
            'section' => 'B',
            'delivery_mode' => 'online',
            'status' => OfferingStatus::Published,
            'approved_by' => $this->officer->id,
            'approved_at' => now(),
        ]);
        $policy = GradingPolicy::forceCreate([
            'name' => 'Field visits',
            'version' => 1,
            'rounding_rule' => RoundingRule::HalfUp,
        ]);
        $book = Gradebook::forceCreate(['offering_id' => $offering->id, 'policy_id' => $policy->id]);

        return (object) [
            'item' => AssessmentItem::forceCreate([
                'gradebook_id' => $book->id,
                'title' => 'Field report',
                'kind' => ItemKind::Assignment,
                'weight_percent' => '100',
                'maximum_score' => '20',
                'rubric' => null,
            ]),
            'learner' => Enrolment::factory()->create(['offering_id' => $offering->id]),
        ];
    }
}
