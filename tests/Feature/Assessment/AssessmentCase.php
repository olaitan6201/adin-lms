<?php

namespace Tests\Feature\Assessment;

use App\Enums\Assessment\ItemKind;
use App\Enums\Assessment\RoundingRule;
use App\Enums\OfferingStatus;
use App\Models\AcademicSession;
use App\Models\AssessmentItem;
use App\Models\CurriculumCourse;
use App\Models\Enrolment;
use App\Models\EntryCohort;
use App\Models\Gradebook;
use App\Models\GradingPolicyItem;
use App\Models\Lecturer;
use App\Models\Offering;
use App\Models\Semester;
use App\Models\TeachingAllocation;
use App\Models\User;
use App\Services\Assessment\AssessmentPolicy;
use App\Services\Assessment\ComponentPresets;
use App\Services\Assessment\GradebookPolicyWriter;
use App\Services\Assessment\GradebookSetScales;
use App\Services\Assessment\GradeBoundaryScale;
use Database\Seeders\AuthoritySeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\BuildsAdmissionSets;
use Tests\TestCase;

abstract class AssessmentCase extends TestCase
{
    use BuildsAdmissionSets;
    use RefreshDatabase;

    protected Offering $offering;

    protected Enrolment $member;

    protected EntryCohort $set;

    protected AcademicSession $session;

    protected User $marker;

    protected User $officer;

    protected string $desk;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->seed(AuthoritySeeder::class);
        $this->offering = Offering::factory()->create(['curriculum_course_id' => CurriculumCourse::factory()]);
        $this->member = Enrolment::factory()->create(['offering_id' => $this->offering->id]);
        $lecturer = Lecturer::factory()->create();
        $this->marker = $lecturer->user;
        $this->officer = User::factory()->create();
        $this->offering->forceFill([
            'status' => OfferingStatus::Published,
            'semester_id' => Semester::factory()->create()->id,
            'section' => 'A',
            'delivery_mode' => 'online',
            'approved_by' => $this->officer->id,
            'approved_at' => now(),
        ])->save();
        TeachingAllocation::factory()->create([
            'offering_id' => $this->offering->id,
            'lecturer_id' => $lecturer->id,
        ]);
        $this->artisan('authority:grant', [
            'user' => $this->marker->id,
            'role' => 'lecturer',
            'scope' => 'offering:'.$this->offering->id,
        ])->assertSuccessful();
        $this->artisan('authority:grant', [
            'user' => $this->officer->id,
            'role' => 'examination_officer',
            'scope' => 'institution',
        ])->assertSuccessful();
        $this->set = $this->admissionSet('2026', '2026 intake');
        $this->session = AcademicSession::factory()->create(['label' => '2026 intake']);
        $this->placeInSet($this->member, $this->set, $this->officer, 1, null, $this->session);
        app(GradeBoundaryScale::class)->saveSet($this->officer, $this->session, ComponentPresets::boundaries());
        $this->desk = "/lecturer/gradebook/{$this->offering->id}/setup";
    }

    protected function as(User $user): static
    {
        return $this->actingAs($user)->withSession(['security.mfa_user' => $user->id]);
    }

    /** @return array{components: list<array<string, mixed>>} */
    protected function components(): array
    {
        return ['components' => [['key' => 'exam', 'weight' => '100']]];
    }

    /**
     * The course's grading policy and its assessment records written straight to the tables. Each door
     * validates the shape it owns, so a fixture states the record instead of replaying a form. By default the
     * boundaries are the ones an activation pins, never a scale invented for the fixture.
     *
     * A grading policy is versioned configuration, so a caller studying the policy itself rather than the doors
     * around it passes the rounding rule the version carries and the boundary payload it pins — the same two
     * inputs GradebookPolicyWriter receives from ActivateGradebook.
     *
     * @param  list<array{title: string, kind: string, weight?: string, maximum?: string, guide?: string, criteria?: list<array<string, mixed>>}>  $items
     * @param  array<string, mixed>|null  $scales
     */
    protected function makeBook(
        array $items,
        RoundingRule $rounding = RoundingRule::HalfUp,
        ?array $scales = null,
    ): void {
        $policy = app(GradebookPolicyWriter::class)->write(
            $this->offering,
            ['rounding' => $rounding] + ($scales ?? $this->pinnedScales()),
            $this->officer,
            "Offering {$this->offering->id}",
        );
        $book = Gradebook::forceCreate(['offering_id' => $this->offering->id, 'policy_id' => $policy->id]);
        foreach ($items as $position => $row) {
            $maximum = $row['maximum'] ?? '10';
            $kind = ItemKind::from($row['kind']);
            $record = [
                'title' => $row['title'],
                'kind' => $kind,
                'weight_percent' => $row['weight'] ?? (string) (100 / count($items)),
                'maximum_score' => $maximum,
                'rubric' => AssessmentPolicy::rubric([
                    'rubric' => $row['guide'] ?? '',
                    'criteria' => $row['criteria'] ?? [],
                    'maximum' => $maximum,
                ], $kind),
            ];
            $item = AssessmentItem::forceCreate(['gradebook_id' => $book->id] + $record);
            GradingPolicyItem::forceCreate([
                'policy_id' => $policy->id,
                'assessment_item_id' => $item->id,
                'position' => $position,
            ] + $record);
        }
    }

    /**
     * The boundaries the gradebook is graded against: the versioned scale of every admission set in the
     * roster, exactly as ActivateGradebook pins them. A roster without sets keeps the institutional A–F
     * scale ungrouped.
     *
     * @return array<string, mixed>
     */
    private function pinnedScales(): array
    {
        $scales = app(GradebookSetScales::class)->forActivation($this->offering);
        if ($scales === null) {
            return ['boundaries' => ComponentPresets::boundaries(), 'grade_scale_version' => null];
        }

        $groups = [];
        foreach ($scales as $cohortId => $scale) {
            $groups[] = [
                'cohort_id' => $cohortId,
                'version' => $scale['version'],
                'boundaries' => $scale['boundaries'],
            ];
        }

        return ['boundary_groups' => $groups];
    }

    /** @param list<string> $kinds */
    protected function setupItems(array $kinds): void
    {
        $this->makeBook(array_map(fn (string $kind): array => ['title' => $kind, 'kind' => $kind], $kinds));
        $this->as($this->marker);
        $this->assertSame(count($kinds), AssessmentItem::count());
    }
}
