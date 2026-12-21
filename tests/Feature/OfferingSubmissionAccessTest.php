<?php

namespace Tests\Feature;

use App\Enums\OfferingStatus;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Assessment\AssessmentCase;
use Tests\Support\BuildsAssignmentDesk;

final class OfferingSubmissionAccessTest extends AssessmentCase
{
    use BuildsAssignmentDesk;

    #[DataProvider('unavailable')]
    public function test_unavailable_offerings_reject_new_submissions(OfferingStatus $status): void
    {
        $assignment = $this->configuredAssignment();
        $this->offering->forceFill(['status' => $status])->save();

        $this->as($this->member->student->user)
            ->post("/assignments/{$assignment->id}", ['body' => 'New answer.'])
            ->assertNotFound();

        $this->assertDatabaseCount('submission_versions', 0);
        $this->assertDatabaseCount('submissions', 0);
    }

    public function test_unpublishing_preserves_the_existing_submission_history(): void
    {
        $assignment = $this->configuredAssignment();
        $version = $this->submit($assignment);
        $this->offering->forceFill(['status' => OfferingStatus::Unpublished])->save();

        $this->as($this->member->student->user)->get("/assignments/{$assignment->id}")
            ->assertOk()->assertSee('My answer.');
        $this->as($this->member->student->user)
            ->post("/assignments/{$assignment->id}", ['body' => 'Replacement answer.'])
            ->assertNotFound();

        $this->assertDatabaseCount('submission_versions', 1);
        $this->assertSame('My answer.', $version->fresh()->body);
    }

    public static function unavailable(): array
    {
        return array_map(fn (OfferingStatus $status): array => [$status], [
            OfferingStatus::Draft, OfferingStatus::Unpublished, OfferingStatus::Archived,
        ]);
    }
}
