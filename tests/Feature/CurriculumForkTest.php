<?php

namespace Tests\Feature;

use App\Enums\CurriculumStatus;
use App\Models\AuditLog;
use App\Models\CourseOutcome;
use App\Models\Curriculum;
use App\Models\CurriculumCourse;
use App\Models\Offering;
use App\Models\OutcomeMapping;
use App\Models\Prerequisite;
use App\Models\ProgrammeOutcome;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\AcademicAccess;
use Tests\TestCase;

/**
 * Track B / LMS-05-01 — an approved version is revised by forking, never in place.
 *
 * The approved row is what offerings cite, so writing over it would silently rewrite the plan a running course
 * was built from. `fork` opens the next Draft for the same programme and carries the course list, prerequisite
 * edges, outcomes and mappings across as new rows, with the trail naming both ends.
 */
final class CurriculumForkTest extends TestCase
{
    use AcademicAccess, RefreshDatabase;

    /** @var array<string, mixed> A payload every rule accepts, so only the record can refuse it. */
    private const FIELDS = [
        'title' => 'Compiler Construction',
        'description' => 'Scanning, parsing and code generation.',
        'outline' => "Lex\nParse",
        'credits' => '4',
        'semester_position' => 2,
        'compulsory' => true,
    ];

    #[Test]
    public function an_approved_version_refuses_every_write(): void
    {
        $this->academicUser('super_admin');
        $approved = $this->approved();
        $base = "/academics/curriculum/$approved->id";
        $entry = CurriculumCourse::where('curriculum_id', $approved->id)->firstOrFail();
        $audits = AuditLog::count();
        $payload = self::FIELDS + ['level_id' => $entry->level_id];

        $this->post("$base/entries", $payload + ['code' => 'CS-402'])->assertSessionHasErrors('status');
        $this->patch("$base/entries/$entry->id", $payload)->assertSessionHasErrors('status');
        $this->post("$base/entries/$entry->id/prerequisites", ['required_entry_id' => (string) Str::uuid7()])
            ->assertSessionHasErrors('status');

        $this->assertSame(['Concurrent Systems', 'Foundations of Programming'], $this->titles($approved));
        $this->assertDatabaseMissing('courses', ['code' => 'CS-402']);
        $this->assertSame($audits, AuditLog::count());
    }

    #[Test]
    public function forking_carries_the_plan_into_the_next_draft_without_touching_the_approved_version(): void
    {
        $actor = $this->academicUser('super_admin');
        $approved = $this->approved();
        $edges = Prerequisite::sole();

        $this->post("/academics/curriculum/$approved->id/fork")->assertRedirect();
        $draft = Curriculum::where('programme_id', $approved->programme_id)->where('version', 2)->sole();

        $this->assertSame(CurriculumStatus::Draft, $draft->status);
        $this->assertNull($draft->approved_by);
        $this->assertSame('CCMAS 2023', $draft->framework_revision);
        $this->assertSame($this->titles($approved), $this->titles($draft));
        $this->assertSame(4, CurriculumCourse::count());
        $this->assertSame(2, Prerequisite::count());
        $this->assertSame(2, ProgrammeOutcome::count());
        $this->assertSame(2, CourseOutcome::count());
        $this->assertSame(2, OutcomeMapping::count());

        $copies = CurriculumCourse::where('curriculum_id', $draft->id)->pluck('id')->all();
        $carried = Prerequisite::where('id', '!=', $edges->id)->sole();
        $this->assertSame($edges->required_course_id, $carried->required_course_id);
        $this->assertContains($carried->curriculum_course_id, $copies);
        $this->assertNotContains($edges->curriculum_course_id, $copies);
        $mapped = OutcomeMapping::whereIn('course_outcome_id', CourseOutcome::whereIn('curriculum_course_id', $copies)->pluck('id'))
            ->sole();
        $this->assertContains($mapped->programme_outcome_id, ProgrammeOutcome::where('curriculum_id', $draft->id)->pluck('id')->all());

        $this->assertSame(CurriculumStatus::Approved, $approved->refresh()->status);
        $this->assertSame($actor->id, $approved->approved_by);
        $this->assertSame($edges->curriculum_course_id, Prerequisite::findOrFail($edges->id)->curriculum_course_id);
        $audit = AuditLog::where('action', 'curriculum.pathway.forked')->sole();
        $this->assertSame($actor->id, $audit->actor_id);
        $this->assertSame(AuditLog::key('curricula', $draft->id), $audit->subject_key);
        $this->assertSame(['from' => $approved->id, 'version' => 2], $audit->details);
    }

    #[Test]
    public function a_fork_leaves_an_offering_on_the_version_it_was_made_from(): void
    {
        $this->academicUser('super_admin');
        $approved = $this->approved();
        $entry = CurriculumCourse::where('curriculum_id', $approved->id)->where('title', 'Concurrent Systems')->sole();
        $offering = Offering::factory()->create(['curriculum_course_id' => $entry->id]);

        $this->post("/academics/curriculum/$approved->id/fork")->assertRedirect();
        $this->assertSame($entry->id, $offering->refresh()->curriculum_course_id);
        $this->assertSame(2, Curriculum::where('programme_id', $approved->programme_id)->count());
    }

    #[Test]
    public function a_version_that_was_never_approved_cannot_be_forked(): void
    {
        $this->academicUser('super_admin');
        $draft = $this->authored();
        $reviewed = $this->authored();
        $this->post("/academics/curriculum/$reviewed->id/review", ['status' => 'draft'])->assertSessionHasNoErrors();

        $this->post("/academics/curriculum/$draft->id/fork")->assertSessionHasErrors('status');
        $this->post("/academics/curriculum/$reviewed->id/fork")->assertSessionHasErrors('status');
        $this->assertSame(1, Curriculum::where('programme_id', $draft->programme_id)->count());
        $this->assertSame(0, AuditLog::where('action', 'curriculum.pathway.forked')->count());
    }

    /** @return list<string> The version's course titles, ordered so a copy can be compared to its source. */
    private function titles(Curriculum $version): array
    {
        return CurriculumCourse::where('curriculum_id', $version->id)->pluck('title')->sort()->values()->all();
    }

    /** A draft version carrying two courses, an edge, one outcome of each kind and the mapping between them. */
    private function authored(): Curriculum
    {
        $version = Curriculum::factory()->create(['framework_revision' => 'CCMAS 2023']);
        $core = CurriculumCourse::factory()->create([
            'curriculum_id' => $version->id,
            'title' => 'Foundations of Programming',
        ]);
        $advanced = CurriculumCourse::factory()->create([
            'curriculum_id' => $version->id,
            'title' => 'Concurrent Systems',
        ]);
        Prerequisite::forceCreate([
            'curriculum_course_id' => $advanced->id,
            'required_course_id' => $core->course_id,
        ]);
        $outcome = ProgrammeOutcome::forceCreate([
            'curriculum_id' => $version->id,
            'statement' => 'Reason about the cost of a design.',
        ]);
        $learned = CourseOutcome::forceCreate([
            'curriculum_course_id' => $core->id,
            'statement' => 'Choose a data structure and defend it.',
        ]);
        OutcomeMapping::forceCreate([
            'course_outcome_id' => $learned->id,
            'programme_outcome_id' => $outcome->id,
        ]);

        return $version;
    }

    private function approved(): Curriculum
    {
        $version = $this->authored();
        $this->post("/academics/curriculum/$version->id/review", ['status' => 'draft'])->assertSessionHasNoErrors();
        $this->post("/academics/curriculum/$version->id/approve", ['status' => 'reviewed'])->assertSessionHasNoErrors();

        return $version->refresh();
    }
}
