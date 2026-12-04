<?php

namespace Tests\Support;

use App\Enums\Assessment\ModerationStatus;
use App\Enums\OfferingDeliveryMode;
use App\Enums\OfferingStatus;
use App\Models\AcademicSession;
use App\Models\AssessmentItem;
use App\Models\Enrolment;
use App\Models\Gradebook;
use App\Models\GradeBoundary;
use App\Models\GradingPolicy;
use App\Models\Lecturer;
use App\Models\Offering;
use App\Models\Semester;
use App\Models\User;
use Database\Seeders\AuthoritySeeder;

/**
 * The ACC302 gradebook with five weighted items, four learners spread across the four result
 * stages and a second score revision in the history, beside a foreign ENG210 offering.
 */
trait BuildsLecturerGradebook
{
    use BuildsGradebookRecords;
    use BuildsLecturerRecords;

    /**
     * @return array{
     *     user: User,
     *     stranger: User,
     *     offering: Offering,
     *     foreign: Offering,
     *     book: Gradebook,
     *     items: array<string, AssessmentItem>,
     *     learners: array<string, Enrolment>
     * }
     */
    private function gradebookFixture(): array
    {
        $this->seed(AuthoritySeeder::class);
        $term = Semester::factory()->create([
            'session_id' => AcademicSession::factory()->create([
                'label' => '2026/2027',
                'starts_on' => now()->subMonths(6)->toDateString(),
                'ends_on' => now()->addMonths(6)->toDateString(),
            ])->id,
            'position' => 1,
            'starts_on' => now()->subMonth()->toDateString(),
            'ends_on' => now()->addMonths(4)->toDateString(),
        ]);
        $user = User::factory()->create(['full_name' => 'Amara Okeke']);
        $offering = $this->offering($term, 'ACC302', 'Financial Accounting', OfferingDeliveryMode::FaceToFace, OfferingStatus::Published);
        $this->allocate($user, Lecturer::factory()->create(['user_id' => $user->id]), $offering);
        $stranger = User::factory()->create(['full_name' => 'Tunde Bello']);
        $foreign = $this->offering($term, 'ENG210', 'Narrative Voice', OfferingDeliveryMode::Online, OfferingStatus::Published);
        $this->allocate($stranger, Lecturer::factory()->create(['user_id' => $stranger->id]), $foreign);

        $policy = GradingPolicy::forceCreate([
            'offering_id' => $offering->id,
            'name' => 'ACC302 assessment policy',
            'version' => 1,
            'rounding_rule' => 'half_up',
        ]);
        foreach ([['A', '75'], ['B', '60'], ['C', '50'], ['F', '0']] as $boundary) {
            GradeBoundary::forceCreate([
                'policy_id' => $policy->id,
                'grade' => $boundary[0],
                'minimum_percent' => $boundary[1],
            ]);
        }
        $book = Gradebook::forceCreate([
            'offering_id' => $offering->id,
            'policy_id' => $policy->id,
        ]);
        $items = $this->gradebookItems($book);
        $learners = [
            'entered' => $this->gradebookLearner($offering, 'Ifeoma Nwosu', 'ACC/001'),
            'moderation' => $this->gradebookLearner($offering, 'Segun Adeyemi', 'ACC/002'),
            'approved' => $this->gradebookLearner($offering, 'Halima Bello', 'ACC/003'),
            'published' => $this->gradebookLearner($offering, 'Emeka Obi', 'ACC/004'),
        ];
        foreach ($items as $item) {
            $this->gradebookMark($item, $learners['entered'], '10', $user, 'Registered at the desk.');
        }
        $this->gradebookMark($items['participation'], $learners['approved'], '7', $user, 'Register checked.');
        $this->gradebookMark($items['participation'], $learners['approved'], '8', $user, 'Register recounted.');

        $this->gradebookResult($learners['moderation'], $policy, '67.50', 'B', ModerationStatus::Pending);
        $this->gradebookResult($learners['approved'], $policy, '78.00', 'A', ModerationStatus::Approved, $user);
        $this->gradebookResult($learners['published'], $policy, '81.00', 'A', ModerationStatus::Approved, $user, now()->subDays(3));

        return [
            'user' => $user,
            'stranger' => $stranger,
            'offering' => $offering,
            'foreign' => $foreign,
            'book' => $book,
            'items' => $items,
            'learners' => $learners,
        ];
    }

    private function actingAsLecturer(User $user): static
    {
        return $this->withSession(['security.mfa_user' => $user->id])->actingAs($user->fresh());
    }

    private function grantExaminationsOffice(User $user): User
    {
        $this->artisan('authority:grant', [
            'user' => $user->id,
            'role' => 'examination_officer',
            'scope' => 'institution',
        ])->assertSuccessful();

        return $user->fresh();
    }

    /** @return array<string, mixed> */
    private function openGradebook(User $user, ?string $offering = null): array
    {
        $path = $offering === null ? '/lecturer/gradebook' : '/lecturer/gradebook/'.$offering;
        $page = $this->withSession(['security.mfa_user' => $user->id])
            ->actingAs($user->fresh())
            ->get($path);
        $page->assertOk();

        return $page->inertiaProps();
    }
}
