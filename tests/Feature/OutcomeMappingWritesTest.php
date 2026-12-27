<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\CourseOutcome;
use App\Models\Curriculum;
use App\Models\CurriculumCourse;
use App\Models\OutcomeMapping;
use App\Models\ProgrammeOutcome;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Page;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\AcademicAccess;
use Tests\Support\StoredJson;
use Tests\TestCase;

/**
 * Track B / LMS-05-02 — the coverage map is written through the HTTP boundary.
 *
 * A mapping is the record that a course outcome serves something the programme promises, so it is the difference
 * between a plan that lists courses and one that claims learning. Each write names both ends in the trail, and a
 * replay of the same pair records nothing twice: the quality lead who clicks save twice has not mapped anything
 * a second time.
 */
final class OutcomeMappingWritesTest extends TestCase
{
    use AcademicAccess, RefreshDatabase;

    #[Test]
    public function a_course_outcome_is_mapped_once_and_reaches_the_coverage_map(): void
    {
        $actor = $this->academicUser('super_admin');
        $version = Curriculum::factory()->create();
        [$learned, $target] = $this->outcomes($version);
        $door = "/academics/curriculum/$version->id/outcome-mappings";

        $this->post($door, $this->payload($learned, $target))->assertSessionHasNoErrors()->assertRedirect();
        $mapping = OutcomeMapping::sole();
        $this->assertSame($learned->id, $mapping->course_outcome_id);
        $this->assertSame($target->id, $mapping->programme_outcome_id);

        $audit = AuditLog::where('action', 'curriculum.pathway.outcome_mapped')->sole();
        $this->assertSame($actor->id, $audit->actor_id);
        $this->assertSame(AuditLog::key('outcome_mappings', $mapping->id), $audit->subject_key);
        $this->assertSame(
            ['course_outcome' => $learned->id, 'programme_outcome' => $target->id],
            $audit->details,
        );

        $this->post($door, $this->payload($learned, $target))->assertSessionHasNoErrors();
        $this->assertSame(1, OutcomeMapping::count());
        $this->assertSame(1, AuditLog::where('action', 'curriculum.pathway.outcome_mapped')->count());

        $this->get("/academics/curriculum/$version->id")->assertInertia(fn (Page $page) => $page
            ->has('mappings', 1)
            ->where('mappings.0.id', $mapping->id)
            ->where('mappings.0.course_outcome_id', $learned->id)
            ->where('mappings.0.programme_outcome_id', $target->id));
    }

    #[Test]
    public function a_mapping_is_repointed_in_place_and_records_both_pairs(): void
    {
        $this->academicUser('super_admin');
        $version = Curriculum::factory()->create();
        [$learned, $first] = $this->outcomes($version);
        $second = ProgrammeOutcome::forceCreate([
            'curriculum_id' => $version->id,
            'statement' => 'Work as part of a team that ships.',
        ]);
        $this->post("/academics/curriculum/$version->id/outcome-mappings", $this->payload($learned, $first))
            ->assertSessionHasNoErrors();
        $mapping = OutcomeMapping::sole();

        $this->patch($this->door($version, $mapping), $this->payload($learned, $second))->assertSessionHasNoErrors();
        $this->assertSame($second->id, $mapping->refresh()->programme_outcome_id);
        $this->assertSame(1, OutcomeMapping::count());
        $this->assertSame(2, ProgrammeOutcome::count());

        $this->assertContains(
            StoredJson::ordered(['from' => ['course_outcome' => $learned->id, 'programme_outcome' => $first->id],
                'to' => ['course_outcome' => $learned->id, 'programme_outcome' => $second->id]]),
            array_map(StoredJson::ordered(...),
                AuditLog::where('action', 'curriculum.pathway.outcome_mapped')->pluck('details')->all()),
        );
    }

    #[Test]
    public function a_pair_that_is_already_mapped_is_not_mapped_again(): void
    {
        $this->academicUser('super_admin');
        $version = Curriculum::factory()->create();
        [$learned, $first] = $this->outcomes($version);
        $second = ProgrammeOutcome::forceCreate([
            'curriculum_id' => $version->id,
            'statement' => 'Work as part of a team that ships.',
        ]);
        $door = "/academics/curriculum/$version->id/outcome-mappings";
        $this->post($door, $this->payload($learned, $first))->assertSessionHasNoErrors();
        $this->post($door, $this->payload($learned, $second))->assertSessionHasNoErrors();
        $moved = OutcomeMapping::where('programme_outcome_id', $second->id)->sole();

        $this->patch($this->door($version, $moved), $this->payload($learned, $first))
            ->assertSessionHasErrors('programme_outcome_id');
        $this->assertSame($second->id, $moved->refresh()->programme_outcome_id);
        $this->assertSame(2, OutcomeMapping::count());
    }

    #[Test]
    public function a_removed_mapping_withdraws_the_link_and_keeps_both_outcomes(): void
    {
        $actor = $this->academicUser('super_admin');
        $version = Curriculum::factory()->create();
        [$learned, $target] = $this->outcomes($version);
        $this->post("/academics/curriculum/$version->id/outcome-mappings", $this->payload($learned, $target))
            ->assertSessionHasNoErrors();
        $mapping = OutcomeMapping::sole();
        $pair = ['course_outcome' => $learned->id, 'programme_outcome' => $target->id];

        $this->delete($this->door($version, $mapping))->assertSessionHasNoErrors()->assertRedirect();
        $this->assertDatabaseCount('outcome_mappings', 0);
        $this->assertSame(1, CourseOutcome::count());
        $this->assertSame(1, ProgrammeOutcome::count());

        $audit = AuditLog::where('action', 'curriculum.pathway.outcome_removed')->sole();
        $this->assertSame($actor->id, $audit->actor_id);
        $this->assertSame(AuditLog::key('outcome_mappings', $mapping->id), $audit->subject_key);
        $this->assertSame($pair, $audit->details);
        $this->get("/academics/curriculum/$version->id")->assertInertia(fn (Page $page) => $page
            ->has('mappings', 0)
            ->has('courseOutcomes', 1)
            ->has('programmeOutcomes', 1));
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

    /**
     * One outcome of each kind for the version, on its own assigned course.
     *
     * @return array{CourseOutcome, ProgrammeOutcome}
     */
    private function outcomes(Curriculum $version): array
    {
        $entry = CurriculumCourse::factory()->create(['curriculum_id' => $version->id]);
        $learned = CourseOutcome::forceCreate([
            'curriculum_course_id' => $entry->id,
            'statement' => 'Choose a data structure and defend it.',
        ]);
        $target = ProgrammeOutcome::forceCreate([
            'curriculum_id' => $version->id,
            'statement' => 'Reason about the cost of a design.',
        ]);

        return [$learned, $target];
    }
}
