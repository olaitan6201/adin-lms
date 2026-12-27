<?php

namespace Tests\Feature;

use App\Enums\OfferingAuditAction;
use App\Enums\OfferingStatus;
use App\Models\AuditLog;
use App\Models\Offering;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\AcademicAccess;
use Tests\Support\BuildsLinkedDelivery;
use Tests\Support\BuildsPortalCatalogue;
use Tests\Support\BuildsPortalDelivery;
use Tests\Support\StoredJson;
use Tests\TestCase;

/**
 * Track B / LMS-06-01 — what each desk still reads once a course stops being published.
 *
 * Publication is the learners' door rather than the staff's: withdrawing a course takes it out of every
 * learner surface while the lecturer who taught it keeps the workspace, the roster, the classroom, the
 * register and the gradebook. The course is the one `BuildsLinkedDelivery` assembles — feed rows, approved
 * plan, hired and allocated lecturer, `roster:link`-bound learner — because a status predicate that only
 * some surfaces carry is invisible to a fixture that hand-placed the rows. Each withdrawal is audited with
 * the same actor, from and to as the publication decisions, since the ledger is what makes the door
 * attributable.
 */
final class OfferingStateReadbackTest extends TestCase
{
    use AcademicAccess, BuildsLinkedDelivery, BuildsPortalCatalogue, BuildsPortalDelivery, RefreshDatabase;

    #[Test]
    public function a_published_offering_is_open_to_its_learner_and_its_lecturer(): void
    {
        $this->academicUser('super_admin');
        [$offering, $learner, $teacher] = $this->linkedDelivery();

        $this->assertSame(['CSC101'], $this->register($learner));
        $card = $this->props('/student/courses')['courses']['courses'][0];
        $this->assertSame($teacher->full_name, $card['lecturer']);
        $this->get("/student/courses/$offering->id")->assertOk();
        $this->assertSame('Published', $this->stateLabel($teacher, $offering));
        $this->teachingDesks($teacher, $offering);
    }

    #[Test]
    public function an_unpublished_offering_leaves_the_learner_and_stays_on_the_teaching_desks(): void
    {
        $actor = $this->academicUser('super_admin');
        [$offering, $learner, $teacher] = $this->linkedDelivery();
        $this->post("/academics/delivery/$offering->id/unpublish")->assertSessionHasNoErrors();

        $this->assertSame(OfferingStatus::Unpublished, $offering->refresh()->status);
        $this->closedToLearner($learner, $offering);
        $this->assertSame('Unpublished', $this->stateLabel($teacher, $offering));
        $this->teachingDesks($teacher, $offering);

        $audit = AuditLog::where('action', OfferingAuditAction::OfferingUnpublished->value)->sole();
        $this->assertSame($actor->id, $audit->actor_id);
        $this->assertSame(
            StoredJson::ordered(['from' => 'published', 'to' => 'unpublished']),
            StoredJson::ordered($audit->details),
        );
    }

    #[Test]
    public function an_archived_offering_leaves_the_learner_and_keeps_the_teaching_record_readable(): void
    {
        $actor = $this->academicUser('super_admin');
        [$offering, $learner, $teacher] = $this->linkedDelivery();
        $this->post("/academics/delivery/$offering->id/archive")->assertSessionHasNoErrors();

        $this->assertSame(OfferingStatus::Archived, $offering->refresh()->status);
        $this->closedToLearner($learner, $offering);
        $this->assertSame('Archived', $this->stateLabel($teacher, $offering));
        $this->teachingDesks($teacher, $offering);
        $registered = DB::table('enrolments')->where('offering_id', $offering->id)
            ->where('status', 'registered')->count();
        $this->assertSame(2, $registered);

        $audit = AuditLog::where('action', OfferingAuditAction::OfferingArchived->value)->sole();
        $this->assertSame($actor->id, $audit->actor_id);
        $this->assertSame(
            StoredJson::ordered(['from' => 'published', 'to' => 'archived']),
            StoredJson::ordered($audit->details),
        );
    }

    /** @return list<string> The course codes the learner's own register lists. */
    private function register(User $learner): array
    {
        $this->as($learner);

        return array_column($this->props('/student/courses')['courses']['courses'], 'code');
    }

    /** Nothing on the learner's desks names the course, and the player refuses it outright. */
    private function closedToLearner(User $learner, Offering $offering): void
    {
        $this->assertSame([], $this->register($learner));
        $description = $this->props('/student/courses')['courses']['description'];
        $this->assertSame('No registered course is published to you yet.', $description);
        $this->get("/student/courses/$offering->id")->assertNotFound();
    }

    private function stateLabel(User $teacher, Offering $offering): string
    {
        $this->as($teacher);
        $rows = $this->props('/lecturer/courses')['courses']['courses'];

        return (string) collect($rows)->firstWhere('id', $offering->id)['stateLabel'];
    }

    /** Every teaching surface the course is worked on through, read by the lecturer allocated to it. */
    private function teachingDesks(User $teacher, Offering $offering): void
    {
        $this->as($teacher);
        foreach ([
            "/lecturer/courses/$offering->id",
            "/lecturer/courses/$offering->id/roster",
            "/lecturer/classroom/$offering->id",
            "/lecturer/attendance/$offering->id",
            "/lecturer/gradebook/$offering->id",
        ] as $desk) {
            $this->get($desk)->assertOk();
        }
    }

    private function as(User $user): void
    {
        $this->actingAs($user)->withSession(['security.mfa_user' => $user->id]);
    }

    /** @return array<string, mixed> */
    private function props(string $path): array
    {
        return $this->get($path)->assertOk()->viewData('page')['props'];
    }
}
