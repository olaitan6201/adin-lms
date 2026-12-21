<?php

namespace Tests\Feature;

use App\Enums\OfferingStatus;
use App\Models\ExaminationAttempt;
use App\Models\Semester;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\Feature\Assessment\AssessmentCase;
use Tests\Support\BuildsCbtDesk;

class OfferingAttemptAccessTest extends AssessmentCase
{
    use BuildsCbtDesk;

    #[TestWith(['draft'])]
    #[TestWith(['unpublished'])]
    #[TestWith(['archived'])]
    public function test_new_attempts_require_a_published_offering(string $status): void
    {
        $this->authorQuestion();
        $exam = $this->scheduleThroughLecturer($this->examItem());
        $this->offering->forceFill(['status' => OfferingStatus::from($status)])->save();
        $this->as($this->member->student->user)->post("/examinations/$exam->id/start")->assertNotFound();
        $this->assertDatabaseCount('examination_attempts', 0);
    }

    public function test_unpublishing_does_not_destroy_or_rewrite_an_existing_attempt(): void
    {
        $this->authorQuestion();
        $exam = $this->scheduleThroughLecturer($this->examItem());
        $this->offering->forceFill([
            'status' => OfferingStatus::Published,
            'semester_id' => Semester::factory()->create()->id,
            'section' => 'A', 'delivery_mode' => 'online',
            'approved_by' => $this->officer->id, 'approved_at' => now(),
        ])->save();
        $this->as($this->member->student->user)->post("/examinations/$exam->id/start")->assertRedirect();
        $attempt = ExaminationAttempt::sole();
        $this->offering->forceFill(['status' => OfferingStatus::Unpublished])->save();
        $this->post("/examinations/$exam->id/start")->assertRedirect("/attempts/$attempt->id");
        $this->assertDatabaseCount('examination_attempts', 1);
        $this->assertSame($attempt->started_at->toIso8601String(), $attempt->fresh()->started_at->toIso8601String());
    }
}
