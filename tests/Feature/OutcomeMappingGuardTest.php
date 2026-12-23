<?php

namespace Tests\Feature;

use App\Enums\CurriculumStatus;
use App\Models\AuditLog;
use App\Models\CourseOutcome;
use App\Models\Curriculum;
use App\Models\CurriculumCourse;
use App\Models\OutcomeMapping;
use App\Models\ProgrammeOutcome;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\AcademicAccess;
use Tests\Support\BuildsCoreCompatibilityGraph;
use Tests\TestCase;

/**
 * Track B / LMS-05-02 — who may map outcomes, and of which version.
 *
 * The coverage map belongs to the quality lead, not to whoever wrote the plan: the door is the compliance or
 * approval gate, so an institutional administrator who can edit the course list is refused here, while the
 * officer who reads quality evidence is not. A version the institutional feed wrote is mappable too, because
 * `portal:hydrate` never writes the outcome tables — the mapping is the institution's own judgement about the
 * plan it received. What is refused is a link that crosses versions, and any write to an approved version.
 */
final class OutcomeMappingGuardTest extends TestCase
{
    use AcademicAccess, BuildsCoreCompatibilityGraph, RefreshDatabase;

    #[Test]
    public function an_outcome_of_another_version_cannot_be_linked(): void
    {
        $this->academicUser('super_admin');
        $version = Curriculum::factory()->create();
        [$learned, $target] = $this->outcomes($version);
        $elsewhere = Curriculum::factory()->create();
        $this->outcomes($elsewhere);
        $door = "/academics/curriculum/$version->id/outcome-mappings";

        $foreignProgramme = ProgrammeOutcome::where('curriculum_id', $elsewhere->id)->sole();
        $foreignCourse = CourseOutcome::whereHas('curriculumCourse', fn ($rows) => $rows->where('curriculum_id', $elsewhere->id))
            ->sole();

        $this->post($door, ['course_outcome_id' => $learned->id, 'programme_outcome_id' => $foreignProgramme->id])
            ->assertSessionHasErrors('mapping');
        $this->post($door, ['course_outcome_id' => $foreignCourse->id, 'programme_outcome_id' => $target->id])
            ->assertSessionHasErrors('mapping');
        $this->assertDatabaseCount('outcome_mappings', 0);
        $this->assertSame(0, AuditLog::where('action', 'curriculum.pathway.outcome_mapped')->count());
    }

    #[Test]
    public function a_mapping_of_another_version_cannot_be_written_through_this_versions_door(): void
    {
        $this->academicUser('super_admin');
        $version = Curriculum::factory()->create();
        $other = Curriculum::factory()->create();
        [$learned, $target] = $this->outcomes($version);
        [$stray, $elsewhere] = $this->outcomes($other);
        $this->post("/academics/curriculum/$other->id/outcome-mappings", $this->payload($stray, $elsewhere))
            ->assertSessionHasNoErrors();
        $mapping = OutcomeMapping::where('course_outcome_id', $stray->id)->sole();

        $this->patch($this->door($version, $mapping), $this->payload($learned, $target))
            ->assertSessionHasErrors('mapping');
        $this->delete($this->door($version, $mapping))->assertSessionHasErrors('mapping');
        $this->assertSame($elsewhere->id, $mapping->refresh()->programme_outcome_id);
        $this->assertSame(1, OutcomeMapping::count());
    }

    #[Test]
    public function an_approved_version_refuses_every_mapping_write(): void
    {
        $this->academicUser('super_admin');
        $version = Curriculum::factory()->create();
        [$learned, $target] = $this->outcomes($version);
        $this->post("/academics/curriculum/$version->id/outcome-mappings", $this->payload($learned, $target))
            ->assertSessionHasNoErrors();
        $this->post("/academics/curriculum/$version->id/review", ['status' => 'draft'])->assertSessionHasNoErrors();
        $this->post("/academics/curriculum/$version->id/approve", ['status' => 'reviewed'])->assertSessionHasNoErrors();
        $mapping = OutcomeMapping::sole();
        $audits = AuditLog::count();

        $this->post("/academics/curriculum/$version->id/outcome-mappings", $this->payload($learned, $target))
            ->assertSessionHasErrors('status');
        $this->patch($this->door($version, $mapping), $this->payload($learned, $target))
            ->assertSessionHasErrors('status');
        $this->delete($this->door($version, $mapping))->assertSessionHasErrors('status');

        $this->assertSame(CurriculumStatus::Approved, $version->refresh()->status);
        $this->assertDatabaseCount('outcome_mappings', 1);
        $this->assertSame($audits, AuditLog::count());
    }

    #[Test]
    public function a_version_the_feed_writes_can_still_be_mapped(): void
    {
        $this->academicUser('quality_assurance_officer');
        $feed = $this->pathwayVersion(CurriculumStatus::Draft);
        $entry = $this->fullAssignment($feed, true);
        $learned = CourseOutcome::forceCreate([
            'curriculum_course_id' => $entry->id,
            'statement' => 'Read the specification before the code.',
        ]);
        $target = ProgrammeOutcome::forceCreate([
            'curriculum_id' => $feed->id,
            'statement' => 'Deliver what the institution promised.',
        ]);

        $this->post("/academics/curriculum/$feed->id/outcome-mappings", $this->payload($learned, $target))
            ->assertSessionHasNoErrors();
        $this->assertDatabaseCount('outcome_mappings', 1);
        $this->assertSame(1, AuditLog::where('action', 'curriculum.pathway.outcome_mapped')->count());
    }

    #[Test]
    public function a_role_that_only_edits_the_plan_cannot_write_the_coverage_map(): void
    {
        $this->academicUser('super_admin');
        $version = Curriculum::factory()->create();
        [$learned, $target] = $this->outcomes($version);
        $this->post("/academics/curriculum/$version->id/outcome-mappings", $this->payload($learned, $target))
            ->assertSessionHasNoErrors();
        $mapping = OutcomeMapping::sole();
        $base = "/academics/curriculum/$version->id/outcome-mappings";
        $this->academicUser('institutional_admin');

        $this->post($base, $this->payload($learned, $target))->assertForbidden();
        $this->patch("$base/$mapping->id", $this->payload($learned, $target))->assertForbidden();
        $this->delete("$base/$mapping->id")->assertForbidden();

        $this->assertDatabaseCount('outcome_mappings', 1);
        $this->assertSame(1, AuditLog::where('action', 'curriculum.pathway.outcome_mapped')->count());
        $this->assertSame(0, AuditLog::where('action', 'curriculum.pathway.outcome_removed')->count());
    }

    /** @return array<string, string> */
    private function payload(CourseOutcome $learned, ProgrammeOutcome $target): array
    {
        return ['course_outcome_id' => $learned->id, 'programme_outcome_id' => $target->id];
    }

    private function door(Curriculum $version, OutcomeMapping $mapping): string
    {
        return "/academics/curriculum/$version->id/outcome-mappings/$mapping->id";
    }

    /** @return array{CourseOutcome, ProgrammeOutcome} */
    private function outcomes(Curriculum $version): array
    {
        $learned = CourseOutcome::forceCreate([
            'curriculum_course_id' => CurriculumCourse::factory()->create(['curriculum_id' => $version->id])->id,
            'statement' => 'Choose a data structure and defend it.',
        ]);
        $target = ProgrammeOutcome::forceCreate([
            'curriculum_id' => $version->id,
            'statement' => 'Reason about the cost of a design.',
        ]);

        return [$learned, $target];
    }
}
