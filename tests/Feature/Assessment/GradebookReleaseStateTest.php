<?php

namespace Tests\Feature\Assessment;

use App\Enums\Assessment\GradebookReleaseState;
use App\Models\User;
use App\Services\Assessment\GradebookRelease;

class GradebookReleaseStateTest extends GradebookPublishCase
{
    public function test_the_panel_classifies_the_sheet_from_the_published_condition(): void
    {
        $release = app(GradebookRelease::class);
        $this->assertSame('no_learners', $release->panel($this->emptyBook())['state']);
        $this->setupItems(['manual']);
        $this->markAndCompute($this->member);
        $panel = $release->panel($this->book());
        $this->assertSame('awaiting_approval', $panel['state']);
        $this->assertSame(1, $panel['awaiting']);
        $this->assertSame(0, $panel['unreleased']);
        $this->assertNull($panel['published']);
        $this->approve($this->member->id);

        $panel = $release->panel($this->book());
        $this->assertSame('ready', $panel['state']);
        $this->assertSame(0, $panel['awaiting']);
        $this->assertSame(1, $panel['unreleased']);

        $this->publish();
        $panel = $release->panel($this->book());
        $this->assertSame('released', $panel['state']);
        $this->assertSame(0, $panel['unreleased']);
        $this->assertSame($this->officer->full_name, $panel['published']['by']);
        $this->assertSame(1, $panel['published']['version']);
        $this->assertSame(1, $panel['published']['results']);
        $this->assertNotEmpty($panel['published']['at']);
    }

    public function test_an_unapproved_correction_takes_a_released_sheet_back_to_awaiting(): void
    {
        $this->setupItems(['manual']);
        $this->markAndCompute($this->member);
        $this->approve($this->member->id);
        $this->publish();
        $this->as($this->marker)->post($this->scorePath(), [
            'enrolment' => $this->member->id, 'points' => '4', 'reason' => 'Recounted script',
        ])->assertRedirect();
        $this->as($this->marker)->post($this->computePath($this->member->id))->assertRedirect();

        $panel = app(GradebookRelease::class)->panel($this->book());

        $this->assertSame('awaiting_approval', $panel['state']);
        $this->assertSame(1, $panel['awaiting']);
        $this->assertSame(1, $panel['published']['version']);
    }

    public function test_only_an_examination_officer_may_authorise_a_publish(): void
    {
        $this->setupItems(['manual']);
        $authorize = fn (User $user): bool => $this->publishRequest($user)->authorize();
        $this->assertTrue($authorize($this->officer));
        $this->assertFalse($authorize($this->marker));
        $this->assertFalse($authorize($this->member->student->user));
    }

    public function test_the_state_enum_gates_the_publish_button(): void
    {
        $this->assertTrue(GradebookReleaseState::Ready->allowsPublish());
        $this->assertFalse(GradebookReleaseState::Released->allowsPublish());
        $this->assertFalse(GradebookReleaseState::AwaitingApproval->allowsPublish());
        $this->assertFalse(GradebookReleaseState::NoLearners->allowsPublish());
    }
}
