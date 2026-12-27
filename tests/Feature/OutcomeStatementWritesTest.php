<?php

namespace Tests\Feature;

use App\Models\AcademicLevel;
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
 * Track B / LMS-05-02 — an editor writes what the version undertakes, through the door alone.
 *
 * The owner ruled that statements are part of the academic-core definition, so the curriculum editor authors them
 * behind `edit-academic-core` while the quality lead only maps them. These tests are the end-to-end half of that
 * ruling: every row a later assertion depends on arrived through a named route, so a person — not a seeder and not
 * `forceCreate` — is what stands between an empty plan and a mapped outcome.
 */
final class OutcomeStatementWritesTest extends TestCase
{
    use AcademicAccess, RefreshDatabase;

    private const PROGRAMME = 'Reason about the cost of a design.';

    private const COURSE = 'Choose a data structure and defend it.';

    /** @var array<string, mixed> The entry the course outcome is written against, posted as the editor would. */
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
    public function an_editor_writes_both_statements_and_the_quality_lead_maps_what_reached_the_map(): void
    {
        $editor = $this->academicUser('institutional_admin');
        $version = Curriculum::factory()->create();
        $base = "/academics/curriculum/$version->id";
        $level = AcademicLevel::factory()->create();

        $this->post("$base/entries", self::ENTRY + ['level_id' => $level->id])->assertSessionHasNoErrors();
        $entry = CurriculumCourse::sole();
        $this->post("$base/entries/$entry->id/course-outcomes", ['statement' => '  '.self::COURSE.' '])
            ->assertSessionHasNoErrors();
        $this->post("$base/programme-outcomes", ['statement' => self::PROGRAMME])->assertSessionHasNoErrors();

        $learned = CourseOutcome::sole();
        $target = ProgrammeOutcome::sole();
        $this->assertSame(self::COURSE, $learned->statement, 'the desk wrote the statement with the padding still on it');
        $this->assertSame($entry->id, $learned->curriculum_course_id);
        $this->assertSame($version->id, $target->curriculum_id);

        $this->assertSame(
            [
                AuditLog::key('course_outcomes', $learned->id) => 'curriculum.pathway.course_outcome_added',
                AuditLog::key('programme_outcomes', $target->id) => 'curriculum.pathway.programme_outcome_added',
            ],
            AuditLog::whereIn('action', [
                'curriculum.pathway.course_outcome_added',
                'curriculum.pathway.programme_outcome_added',
            ])->pluck('action', 'subject_key')->all(),
        );
        $addition = AuditLog::where('subject_key', AuditLog::key('programme_outcomes', $target->id))->sole();
        $this->assertSame($editor->id, $addition->actor_id);
        $this->assertSame(['statement' => self::PROGRAMME], $addition->details);

        $this->academicUser('quality_assurance_officer');
        $this->post("$base/outcome-mappings", [
            'course_outcome_id' => $learned->id,
            'programme_outcome_id' => $target->id,
        ])->assertSessionHasNoErrors();

        $this->get($base)->assertInertia(fn (Page $page) => $page
            ->where('courseOutcomes.0.statement', self::COURSE)
            ->where('programmeOutcomes.0.statement', self::PROGRAMME)
            ->has('mappings', 1)
            ->where('mappings.0.course_outcome_id', $learned->id)
            ->where('mappings.0.programme_outcome_id', $target->id));
    }

    #[Test]
    public function a_revised_statement_keeps_the_map_that_cites_it_and_records_both_lines(): void
    {
        $this->academicUser('institutional_admin');
        $version = $this->authored();
        $base = "/academics/curriculum/$version->id";
        [$learned, $target] = [CourseOutcome::sole(), ProgrammeOutcome::sole()];
        $this->academicUser('quality_assurance_officer');
        $this->post("$base/outcome-mappings", [
            'course_outcome_id' => $learned->id,
            'programme_outcome_id' => $target->id,
        ])->assertSessionHasNoErrors();
        $actor = $this->academicUser('institutional_admin');

        $revised = 'Weigh the cost of a design before committing to it.';
        $this->patch("$base/course-outcomes/$learned->id", ['statement' => self::COURSE])
            ->assertSessionHasNoErrors();
        $this->patch("$base/programme-outcomes/$target->id", ['statement' => $revised])
            ->assertSessionHasNoErrors();

        $this->assertSame(self::COURSE, $learned->refresh()->statement);
        $this->assertSame($revised, $target->refresh()->statement);
        $this->assertSame(1, CourseOutcome::count());
        $this->assertSame(1, ProgrammeOutcome::count());
        $this->assertSame(1, OutcomeMapping::count());

        $trail = AuditLog::where('action', 'curriculum.pathway.programme_outcome_revised')->sole();
        $this->assertSame($actor->id, $trail->actor_id);
        $this->assertSame(
            StoredJson::ordered(['from' => self::PROGRAMME, 'to' => $revised]),
            StoredJson::ordered($trail->details),
            'the trail says which line was replaced, so a revision is readable without the old row');
        $this->assertDatabaseHas('audit_logs', [
            'subject_key' => AuditLog::key('course_outcomes', $learned->id),
            'action' => 'curriculum.pathway.course_outcome_revised',
        ]);
    }

    #[Test]
    public function a_statement_too_long_to_quote_is_refused_before_any_row_exists(): void
    {
        $this->academicUser('institutional_admin');
        $version = Curriculum::factory()->create();
        $entry = CurriculumCourse::factory()->create(['curriculum_id' => $version->id]);
        $base = "/academics/curriculum/$version->id";
        $long = str_repeat('a', 501);
        $audits = AuditLog::count();

        $this->post("$base/programme-outcomes", ['statement' => $long])->assertSessionHasErrors('statement');
        $this->post("$base/programme-outcomes", ['statement' => '   '])->assertSessionHasErrors('statement');
        $this->post("$base/entries/$entry->id/course-outcomes", ['statement' => $long])->assertSessionHasErrors('statement');
        $this->post("$base/programme-outcomes", ['statement' => str_repeat('a', 500)])
            ->assertSessionHasNoErrors();
        $outcome = ProgrammeOutcome::sole();

        $this->assertSame(1, ProgrammeOutcome::count());
        $this->assertSame($audits + 1, AuditLog::count());
        $this->patch("$base/programme-outcomes/$outcome->id", ['statement' => $long])
            ->assertSessionHasErrors('statement');
        $this->assertSame(str_repeat('a', 500), $outcome->refresh()->statement);
    }

    /** A draft version carrying one entry with one outcome of each kind, every row written through a door. */
    private function authored(): Curriculum
    {
        $version = Curriculum::factory()->create();
        $level = AcademicLevel::factory()->create();
        $this->post("/academics/curriculum/$version->id/entries", self::ENTRY + ['level_id' => $level->id])
            ->assertSessionHasNoErrors();
        $entry = CurriculumCourse::sole();
        $this->post("/academics/curriculum/$version->id/entries/$entry->id/course-outcomes", ['statement' => self::COURSE])
            ->assertSessionHasNoErrors();
        $this->post("/academics/curriculum/$version->id/programme-outcomes", ['statement' => self::PROGRAMME])
            ->assertSessionHasNoErrors();

        return $version;
    }
}
