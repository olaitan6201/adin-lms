<?php

namespace Tests\Support;

use App\Enums\CurriculumStatus;
use App\Enums\OfferingStatus;
use App\Enums\RoleCode;
use App\Models\AssessmentItem;
use App\Models\CourseOutcome;
use App\Models\Curriculum;
use App\Models\CurriculumCourse;
use App\Models\Gradebook;
use App\Models\GradingPolicy;
use App\Models\GradingPolicyItem;
use App\Models\LearningMaterial;
use App\Models\MaterialVersion;
use App\Models\Module;
use App\Models\Offering;
use App\Models\OutcomeMapping;
use App\Models\ProgrammeOutcome;
use App\Models\Semester;
use App\Models\TeachingAllocation;
use App\Models\User;
use App\Services\Authority\ChangeRoleGrant;
use Database\Seeders\AuthoritySeeder;

/**
 * The compliance scenario the QA desk proves against, built through the real tables each check
 * reads: an approved catalogue carrying one fully evidenced entry and one deficient entry, plus a
 * published offering with no lesson material at all so the watch state is exercised too.
 */
trait BuildsQualityDesk
{
    private ?User $qualityActor = null;

    private ?CurriculumCourse $sound = null;

    private ?CurriculumCourse $deficient = null;

    private ?Offering $staffed = null;

    private ?Offering $neglected = null;

    private ?Offering $barren = null;

    /** @var array<string, Gradebook> */
    private array $gradebooks = [];

    protected function signInQualityOfficer(): User
    {
        return $this->signInAs(RoleCode::QualityAssuranceOfficer);
    }

    protected function signInWithoutCompliance(): User
    {
        return $this->signInAs(RoleCode::InstitutionalAdmin);
    }

    /** A second compliance reader, built without disturbing the signed-in desk actor. */
    protected function anotherQualityOfficer(): User
    {
        $this->seed(AuthoritySeeder::class);
        $user = User::factory()->create();
        app(ChangeRoleGrant::class)->apply($user->id, RoleCode::QualityAssuranceOfficer, 'institution', false);

        return $user;
    }

    /** An institutional account that can see the platform but holds no compliance read grant. */
    protected function complianceOutsider(): User
    {
        $this->seed(AuthoritySeeder::class);
        $user = User::factory()->create();
        app(ChangeRoleGrant::class)->apply($user->id, RoleCode::InstitutionalAdmin, 'institution', false);

        return $user;
    }

    private function signInAs(RoleCode $role): User
    {
        $this->seed(AuthoritySeeder::class);
        $this->qualityActor = User::factory()->create();
        app(ChangeRoleGrant::class)->apply($this->qualityActor->id, $role, 'institution', false);
        $this->actingAs($this->qualityActor)->withSession(['security.mfa_user' => $this->qualityActor->id]);

        return $this->qualityActor;
    }

    protected function seedComplianceCatalogue(): void
    {
        $catalogue = Curriculum::factory()->create(['status' => CurriculumStatus::Approved]);
        $this->sound = $this->entry($catalogue->id, 'The sound entry files its outline with the catalogue');
        $this->deficient = $this->entry($catalogue->id, null);
        $mapped = ProgrammeOutcome::forceCreate(['curriculum_id' => $catalogue->id, 'statement' => 'Interpret results']);
        ProgrammeOutcome::forceCreate(['curriculum_id' => $catalogue->id, 'statement' => 'Communicate findings']);
        $this->outcome($this->sound, $mapped->id);
        $this->outcome($this->sound, $mapped->id);
        $this->outcome($this->deficient, null);
        $this->staffed = $this->offering($this->sound, 'A1', staffed: true, materials: 'open', weights: [60, 40]);
        $this->neglected = $this->offering($this->deficient, 'A1', staffed: false, materials: 'stored', weights: [60, 45]);
        $this->barren = $this->offering($this->sound, 'B1', staffed: true, materials: 'none', weights: [100]);
    }

    private function entry(string $curriculumId, ?string $outline): CurriculumCourse
    {
        return CurriculumCourse::factory()->create(['curriculum_id' => $curriculumId, 'outline' => $outline]);
    }

    private function outcome(CurriculumCourse $entry, ?string $programmeOutcomeId): void
    {
        $outcome = CourseOutcome::forceCreate(['curriculum_course_id' => $entry->id, 'statement' => 'Apply the method']);

        if ($programmeOutcomeId !== null) {
            OutcomeMapping::forceCreate(['course_outcome_id' => $outcome->id, 'programme_outcome_id' => $programmeOutcomeId]);
        }
    }

    private function offering(CurriculumCourse $entry, string $section, bool $staffed, string $materials, array $weights): Offering
    {
        $offering = Offering::factory()->create([
            'curriculum_course_id' => $entry->id,
            'semester_id' => Semester::factory(),
            'status' => OfferingStatus::Published,
            'section' => $section,
            'delivery_mode' => 'blended',
            'approved_by' => $this->qualityActor?->id,
            'approved_at' => now()->subDay(),
        ]);

        if ($staffed) {
            TeachingAllocation::factory()->create(['offering_id' => $offering->id]);
        }

        $this->materials($offering, $materials);
        $this->policy($offering, $weights);

        return $offering;
    }

    private function materials(Offering $offering, string $mode): void
    {
        if ($mode === 'none') {
            return;
        }

        $material = LearningMaterial::factory()->create(['module_id' => Module::factory()->create(['offering_id' => $offering->id])]);

        if ($mode === 'open') {
            MaterialVersion::factory()->create(['material_id' => $material->id, 'created_by' => $this->qualityActor?->id]);
        }
    }

    private function policy(Offering $offering, array $weights): void
    {
        $policy = GradingPolicy::forceCreate([
            'offering_id' => $offering->id,
            'name' => 'Policy '.$offering->id,
            'version' => 1,
            'rounding_rule' => 'half_up',
            'created_by' => $this->qualityActor?->id,
        ]);
        $gradebook = Gradebook::forceCreate(['offering_id' => $offering->id, 'policy_id' => $policy->id]);
        $this->gradebooks[$offering->id] = $gradebook;
        $position = 0;

        foreach ($weights as $weight) {
            $item = AssessmentItem::forceCreate([
                'gradebook_id' => $gradebook->id,
                'title' => 'Weighted item '.$weight,
                'kind' => 'assignment',
                'weight_percent' => $weight,
                'maximum_score' => 100,
            ]);
            GradingPolicyItem::forceCreate([
                'policy_id' => $policy->id,
                'assessment_item_id' => $item->id,
                'position' => $position++,
                'title' => 'Weighted item '.$weight,
                'kind' => 'assignment',
                'weight_percent' => $weight,
                'maximum_score' => 100,
            ]);
        }
    }

    protected function staffedOffering(): Offering
    {
        return $this->staffed;
    }

    protected function neglectedOffering(): Offering
    {
        return $this->neglected;
    }

    protected function barrenOffering(): Offering
    {
        return $this->barren;
    }

    protected function gradebookFor(Offering $offering): Gradebook
    {
        return $this->gradebooks[$offering->id];
    }
}
