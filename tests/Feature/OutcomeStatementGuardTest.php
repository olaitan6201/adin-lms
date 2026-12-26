<?php

namespace Tests\Feature;

use App\Enums\CurriculumStatus;
use App\Models\AcademicLevel;
use App\Models\AuditLog;
use App\Models\CourseOutcome;
use App\Models\Curriculum;
use App\Models\CurriculumCourse;
use App\Models\ProgrammeOutcome;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\AcademicAccess;
use Tests\Support\BuildsCoreCompatibilityGraph;
use Tests\TestCase;

/**
 * Track B / LMS-05-02 — which version and whose door an outcome statement may be written through.
 *
 * A statement is definition, so it follows the entry doors' rule rather than the coverage map's: only a Draft is
 * open, and a version that has been reviewed or approved is revised by forking. The gate is the editor's — the role
 * that maps outcomes is the one this door refuses, because the owner ruled that the promise and the judgement about
 * it have different authors. What the entry doors refuse but this one admits is a version the feed wrote, because
 * `portal:hydrate` never places an outcome row.
 */
final class OutcomeStatementGuardTest extends TestCase
{
    use AcademicAccess, BuildsCoreCompatibilityGraph, RefreshDatabase;

    private const STATEMENT = 'Explain the trade-off the design makes.';

    private const COURSE = 'Name the cost before coding.';

    /** @var array<string, mixed> One entry the editor would assign, so the two doors can be contrasted. */
    private const ENTRY = [
        'code' => 'CS-301',
        'title' => 'Data Structures',
        'description' => 'Arrays, lists, trees and the cost of each.',
        'outline' => "Arrange\nTraverse\nMeasure",
        'credits' => '4',
        'semester_position' => 1,
        'compulsory' => true,
    ];

    #[Test]
    public function a_version_that_has_left_draft_is_revised_by_forking_not_by_writing(): void
    {
        $this->academicUser('super_admin');
        $version = Curriculum::factory()->create();
        $entry = CurriculumCourse::factory()->create(['curriculum_id' => $version->id]);
        $base = "/academics/curriculum/$version->id";
        $this->post("$base/programme-outcomes", ['statement' => self::STATEMENT])->assertSessionHasNoErrors();
        $this->post("$base/entries/$entry->id/course-outcomes", ['statement' => self::COURSE])
            ->assertSessionHasNoErrors();
        [$promise, $learned] = [ProgrammeOutcome::sole(), CourseOutcome::sole()];

        $this->post("$base/review", ['status' => 'draft'])->assertSessionHasNoErrors();
        $this->refused($base, $promise, $learned);
        $this->assertSame(CurriculumStatus::Reviewed, $version->refresh()->status);

        $this->post("$base/approve", ['status' => 'reviewed'])->assertSessionHasNoErrors();
        $this->refused($base, $promise, $learned);
        $this->assertSame(CurriculumStatus::Approved, $version->refresh()->status);

        $this->post("$base/fork")->assertSessionHasNoErrors();
        $draft = Curriculum::where('programme_id', $version->programme_id)->where('status', 'draft')->sole();
        $carried = ProgrammeOutcome::where('curriculum_id', $draft->id)->sole();
        $this->assertSame(self::STATEMENT, $carried->statement, 'the fork did not carry the promise to the next draft');

        $this->patch("/academics/curriculum/$draft->id/programme-outcomes/$carried->id", ['statement' => 'A promise on the next draft.'])
            ->assertSessionHasNoErrors();
        $this->assertSame('A promise on the next draft.', $carried->refresh()->statement);
        $this->assertSame(self::STATEMENT, $promise->refresh()->statement, 'writing the draft moved the approved version\'s row');
    }

    #[Test]
    public function a_role_that_only_maps_outcomes_cannot_write_one(): void
    {
        $version = Curriculum::factory()->create();
        $entry = CurriculumCourse::factory()->create(['curriculum_id' => $version->id]);
        $promise = ProgrammeOutcome::forceCreate(['curriculum_id' => $version->id, 'statement' => self::STATEMENT]);
        $learned = CourseOutcome::forceCreate(['curriculum_course_id' => $entry->id, 'statement' => self::COURSE]);
        $this->academicUser('quality_assurance_officer');
        $base = "/academics/curriculum/$version->id";

        $this->post("$base/programme-outcomes", ['statement' => 'Another promise.'])->assertForbidden();
        $this->post("$base/entries/$entry->id/course-outcomes", ['statement' => 'Another outcome.'])->assertForbidden();
        $this->patch("$base/programme-outcomes/$promise->id", ['statement' => 'Rewritten by the mapper.'])->assertForbidden();
        $this->patch("$base/course-outcomes/$learned->id", ['statement' => 'Rewritten by the mapper.'])->assertForbidden();

        $this->assertSame(self::STATEMENT, $promise->refresh()->statement);
        $this->assertSame(self::COURSE, $learned->refresh()->statement);
        $this->assertSame(0, AuditLog::whereIn('action', [
            'curriculum.pathway.programme_outcome_added',
            'curriculum.pathway.course_outcome_added',
            'curriculum.pathway.programme_outcome_revised',
            'curriculum.pathway.course_outcome_revised',
        ])->count());
    }

    #[Test]
    public function an_outcome_of_another_version_cannot_be_written_through_this_versions_door(): void
    {
        $this->academicUser('super_admin');
        $version = Curriculum::factory()->create();
        $other = Curriculum::factory()->create();
        $stray = CurriculumCourse::factory()->create(['curriculum_id' => $other->id]);
        $foreign = ProgrammeOutcome::forceCreate(['curriculum_id' => $other->id, 'statement' => self::STATEMENT]);
        $learned = CourseOutcome::forceCreate([
            'curriculum_course_id' => CurriculumCourse::factory()->create(['curriculum_id' => $other->id])->id,
            'statement' => self::STATEMENT,
        ]);
        $base = "/academics/curriculum/$version->id";
        $audits = AuditLog::count();

        $this->post("$base/entries/$stray->id/course-outcomes", ['statement' => self::STATEMENT])
            ->assertSessionHasErrors('entry');
        $this->patch("$base/programme-outcomes/$foreign->id", ['statement' => 'Rewritten as this version\'s own.'])
            ->assertSessionHasErrors('outcome');
        $this->patch("$base/course-outcomes/$learned->id", ['statement' => 'Rewritten as this version\'s own.'])
            ->assertSessionHasErrors('outcome');

        $this->assertDatabaseCount('course_outcomes', 1);
        $this->assertSame(self::STATEMENT, $foreign->refresh()->statement);
        $this->assertSame(self::STATEMENT, $learned->refresh()->statement);
        $this->assertSame($audits, AuditLog::count());
    }

    #[Test]
    public function a_version_the_feed_writes_still_needs_someone_to_write_its_outcomes(): void
    {
        $this->academicUser('institutional_admin');
        $feed = $this->pathwayVersion(CurriculumStatus::Draft);
        $entry = $this->fullAssignment($feed, true);
        $ownEntry = CurriculumCourse::factory()->create(['curriculum_id' => Curriculum::factory()->create()->id]);
        $base = "/academics/curriculum/$feed->id";

        // The contrast the divergence rests on: the same version refuses an entry write, because `portal:hydrate`
        // places courses on every pass, and accepts a statement, because it never places an outcome.
        $this->post("$base/entries", self::ENTRY + ['level_id' => AcademicLevel::factory()->create()->id])
            ->assertSessionHasErrors('status');
        $this->post("$base/programme-outcomes", ['statement' => self::STATEMENT])->assertSessionHasNoErrors();
        $this->post("$base/entries/$entry->id/course-outcomes", ['statement' => 'Deliver the increment named.'])
            ->assertSessionHasNoErrors();
        $this->post("$base/entries/$ownEntry->id/course-outcomes", ['statement' => 'Cross-version entry.'])
            ->assertSessionHasErrors('entry');

        $this->assertSame(1, ProgrammeOutcome::count());
        $this->assertSame(1, CourseOutcome::where('curriculum_course_id', $entry->id)->count());
    }

    /** Every statement door asked to write a closed version, and the rows and trail that must not move. */
    private function refused(string $base, ProgrammeOutcome $promise, CourseOutcome $learned): void
    {
        $audits = AuditLog::count();

        $this->post("$base/programme-outcomes", ['statement' => 'A promise made later.'])->assertSessionHasErrors('status');
        $this->post("$base/entries/$learned->curriculum_course_id/course-outcomes", ['statement' => 'An outcome made later.'])
            ->assertSessionHasErrors('status');
        $this->patch("$base/programme-outcomes/$promise->id", ['statement' => 'A revision made later.'])
            ->assertSessionHasErrors('status');
        $this->patch("$base/course-outcomes/$learned->id", ['statement' => 'A revision made later.'])
            ->assertSessionHasErrors('status');

        $this->assertSame(self::STATEMENT, $promise->refresh()->statement);
        $this->assertSame(self::COURSE, $learned->refresh()->statement);
        $this->assertDatabaseCount('programme_outcomes', 1);
        $this->assertDatabaseCount('course_outcomes', 1);
        $this->assertSame($audits, AuditLog::count(), 'a refused write left a trail entry behind');
    }
}
