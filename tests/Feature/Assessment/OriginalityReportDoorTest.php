<?php

namespace Tests\Feature\Assessment;

use App\Models\Enrolment;
use App\Services\Integrity\OriginalityCheck;
use Tests\Support\BuildsAssignmentDesk;

/**
 * Who may read an originality report, and what a report is allowed to say.
 *
 * The desk fetches this door with `fetch().json()`, so it has to answer as JSON for a marker and as nothing at
 * all for anyone else. A report is as private as the scripts it compares: it points at a matched hand-in by
 * its version, never by the classmate behind it, because the marker already has the names on their own queue.
 */
final class OriginalityReportDoorTest extends AssessmentCase
{
    use BuildsAssignmentDesk;

    public function test_the_report_door_belongs_to_the_marker_and_never_names_the_other_learner(): void
    {
        $assignment = $this->configuredAssignment();
        $mine = $this->submit($assignment);
        $classmate = Enrolment::factory()->create(['offering_id' => $this->offering->id]);
        $this->as($classmate->student->user)->post("/assignments/$assignment->id", ['body' => 'My answer.'])
            ->assertSessionHasNoErrors();
        app(OriginalityCheck::class)->run($mine);
        $url = "/submission-versions/$mine->id/originality";

        $this->as($this->member->student->user)->get($url)->assertForbidden();
        $response = $this->as($this->marker)->get($url)->assertOk();
        $response->assertHeader('Content-Type', 'application/json');
        $report = $response->json();

        $this->assertSame($mine->id, $report['version']);
        $this->assertNotEmpty($report['matches']);
        $this->assertArrayNotHasKey('student', $report['matches'][0]);
        $this->assertStringNotContainsString($classmate->student->matric_number, json_encode($report));
        $this->assertStringNotContainsString($classmate->student->user->full_name, json_encode($report));
    }

    public function test_a_marker_who_does_not_mark_this_item_gets_no_report_at_all(): void
    {
        $assignment = $this->configuredAssignment();
        $version = $this->submit($assignment);
        $outsider = Enrolment::factory()->create(['offering_id' => $this->offering->id])->student->user;

        $this->as($outsider)->get("/submission-versions/$version->id/originality")->assertForbidden();
    }
}
