<?php

namespace Tests\Feature\Assessment;

use App\Models\Enrolment;
use App\Models\OriginalityReport;
use App\Services\Integrity\OriginalityCheck;
use Tests\Support\BuildsAssignmentDesk;

/**
 * What the hand-in surface promises about originality, on the installation it is read on.
 *
 * A learner is told the practice and nothing more: no score, no matched version, no classmate. The notice has
 * to stay honest when the operator switches the engine off or asks for a provider this installation never
 * configured, because a promise of a comparison that does not run is how a student forms a wrong idea of what
 * happens to their script.
 */
final class OriginalityHandinNoticeTest extends AssessmentCase
{
    use BuildsAssignmentDesk;

    public function test_a_learner_is_told_the_script_is_compared_without_being_shown_a_result(): void
    {
        $assignment = $this->configuredAssignment();
        $mine = $this->submit($assignment);
        $classmate = Enrolment::factory()->create(['offering_id' => $this->offering->id]);
        $this->as($classmate->student->user)->post("/assignments/$assignment->id", ['body' => 'My answer.'])
            ->assertSessionHasNoErrors();
        app(OriginalityCheck::class)->run($mine);
        $this->assertGreaterThan(0, OriginalityReport::count());

        $notice = $this->as($this->member->student->user)
            ->get("/assignments/$assignment->id")
            ->assertOk()
            ->inertiaProps('originality');

        $this->assertTrue($notice['checked']);
        $this->assertStringContainsString('compared with the other hand-ins of this assignment', $notice['headline']);
        $this->assertStringContainsString('never moves your score on its own', $notice['detail']);
        $this->assertStringContainsString('checksum only', (string) $notice['limitation']);

        $wire = json_encode($notice);
        $this->assertDoesNotMatchRegularExpression('/[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}/i', $wire, 'A notice carries no version identifier.');
        $this->assertStringNotContainsString('%', $wire);
        $this->assertStringNotContainsString($classmate->student->matric_number, $wire);
    }

    public function test_the_notice_stops_promising_a_comparison_the_installation_never_configured(): void
    {
        config(['integrity.engine' => 'off']);
        $assignment = $this->configuredAssignment();
        $this->submit($assignment);

        $notice = $this->as($this->member->student->user)
            ->get("/assignments/$assignment->id")
            ->assertOk()
            ->inertiaProps('originality');

        $this->assertFalse($notice['checked']);
        $this->assertStringContainsString('read by your marker, and by nobody else', $notice['headline']);
        $this->assertStringNotContainsString('compared', $notice['detail']);
        $this->assertNull($notice['limitation']);
    }

    /**
     * `vendor` is the operator's stated choice, so an unconfigured provider is told as it is: the paid engine
     * did not run. Quietly becoming the bundled one would let a marker read a local score as a purchased one.
     */
    public function test_an_asked_for_but_unconfigured_provider_is_reported_as_not_running(): void
    {
        config(['integrity.engine' => 'vendor', 'services.originality' => ['base_url' => null, 'key' => null]]);
        $assignment = $this->configuredAssignment();
        $this->submit($assignment);

        $notice = $this->as($this->member->student->user)
            ->get("/assignments/$assignment->id")
            ->inertiaProps('originality');

        $this->assertFalse($notice['checked']);
    }
}
