<?php

namespace Tests\Feature\Student;

use App\Enums\OfferingStatus;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\AcademicAccess;
use Tests\Support\BuildsLinkedDelivery;
use Tests\Support\BuildsPortalCatalogue;
use Tests\Support\BuildsPortalDelivery;
use Tests\Support\ReleasesLinkedResult;
use Tests\TestCase;

/**
 * Track B / LMS-06-01 — a released result is academic history, so the course page is not what guards it.
 *
 * Withdrawal takes a course off every learner surface: the register, the player and the downloads all follow
 * the published state. The results screen and its sheet follow the enrolment and the release instead, because
 * a mark the institution published while the course was open does not become unearned when the course is later
 * taken down. The result is released through the doors on the linked tuple, since published_at is the only
 * column these reads answer to.
 */
final class LearnerResultRecordTest extends TestCase
{
    use AcademicAccess, BuildsLinkedDelivery, BuildsPortalCatalogue, BuildsPortalDelivery, RefreshDatabase, ReleasesLinkedResult;

    #[Test]
    public function a_released_result_is_on_the_screen_and_on_its_sheet(): void
    {
        [$released, $learner] = $this->learnerWithResult();

        $this->assertSame(['CSC101'], array_column($this->releasedRows($learner), 'code'));
        $this->assertSame($released->grade, $this->releasedRows($learner)[0]['grade']);
        $this->acting($learner)->get('/student/results/sheet')->assertOk();
    }

    #[Test]
    public function an_unpublished_course_keeps_the_result_and_loses_the_register(): void
    {
        [$released, $learner, $offering, $officer] = $this->learnerWithResult();
        $this->acting($officer)->post("/academics/delivery/$offering->id/unpublish")->assertSessionHasNoErrors();
        $this->assertSame(OfferingStatus::Unpublished, $offering->refresh()->status);

        $this->assertSame([], $this->register($learner));
        $this->assertSame($released->grade, $this->releasedRows($learner)[0]['grade']);
        $this->acting($learner)->get('/student/results/sheet')->assertOk();
    }

    #[Test]
    public function an_archived_course_keeps_the_result_and_refuses_the_player(): void
    {
        [$released, $learner, $offering, $officer] = $this->learnerWithResult();
        $this->acting($officer)->post("/academics/delivery/$offering->id/archive")->assertSessionHasNoErrors();
        $this->assertSame(OfferingStatus::Archived, $offering->refresh()->status);

        $this->assertSame([], $this->register($learner));
        $this->get("/student/courses/$offering->id")->assertNotFound();
        $this->assertSame(['CSC101'], array_column($this->releasedRows($learner), 'code'));
        $this->assertSame($released->grade, $this->releasedRows($learner)[0]['grade']);
    }

    /** The linked course, published, with this learner's approved and released result on it. */
    private function learnerWithResult(): array
    {
        $officer = $this->academicUser('super_admin');
        [$offering, $learner, $teacher] = $this->linkedDelivery();

        $released = $this->releaseResults($offering, $teacher, $officer);

        return [$released[$this->linkedEnrolment($offering, $learner)], $learner, $offering, $officer];
    }

    /** @return list<string> The course codes the learner's own register lists. */
    private function register(User $learner): array
    {
        $this->acting($learner);

        return array_column($this->props('/student/courses')['courses']['courses'], 'code');
    }

    /** @return list<array<string, mixed>> The released rows on the learner's results screen. */
    private function releasedRows(User $learner): array
    {
        $this->acting($learner);

        return $this->props('/student/results')['results']['rows'];
    }

    /** @return array<string, mixed> */
    private function props(string $path): array
    {
        return $this->get($path)->assertOk()->viewData('page')['props'];
    }

    private function acting(User $user): static
    {
        return $this->actingAs($user)->withSession(['security.mfa_user' => $user->id]);
    }
}
