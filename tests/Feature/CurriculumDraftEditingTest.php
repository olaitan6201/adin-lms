<?php

namespace Tests\Feature;

use App\Models\AcademicLevel;
use App\Models\AuditLog;
use App\Models\Curriculum;
use App\Models\CurriculumCourse;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Page;
use Tests\Support\AcademicAccess;
use Tests\TestCase;

/**
 * Track B / LMS-05-01 — the curriculum editor writes the course list of a draft version.
 *
 * Each field the editor owns is written, read back and written again, so the register proves the whole form
 * rather than one column. `code` is the one input that only the assignment accepts: it names the catalogue course
 * the entry points at, and repointing an existing entry would strand the outcomes and prerequisites collected
 * under the old course.
 */
final class CurriculumDraftEditingTest extends TestCase
{
    use AcademicAccess, RefreshDatabase;

    /** @var list<string> The columns the editor owns, in the order the trail records them. */
    private const WRITTEN = ['title', 'description', 'outline', 'credits', 'level_id', 'semester_position', 'compulsory'];

    /** @var array<string, mixed> */
    private const ASSIGNED = [
        'code' => 'CS-305',
        'title' => 'Software Architecture',
        'description' => 'Structure, quality attributes and trade-offs.',
        'outline' => "Layers\nComponents\nFitness functions",
        'credits' => '12.5',
        'semester_position' => 3,
        'compulsory' => true,
    ];

    /** @var array<string, mixed> */
    private const REVISED = [
        'title' => 'Distributed Systems Architecture',
        'description' => 'Failure, consensus and the cost of both.',
        'outline' => "Replicas\nQuorums\nBackpressure",
        'credits' => '6',
        'semester_position' => 7,
        'compulsory' => false,
    ];

    public function test_every_editor_field_round_trips_and_records_the_writer(): void
    {
        $actor = $this->academicUser('super_admin');
        $version = Curriculum::factory()->create();
        $first = AcademicLevel::factory()->create(['label' => '500']);
        $second = AcademicLevel::factory()->create(['label' => '700']);
        $entries = "/academics/curriculum/$version->id/entries";

        $this->post($entries, self::ASSIGNED + ['level_id' => $first->id])
            ->assertSessionHasNoErrors()
            ->assertRedirect();
        $entry = CurriculumCourse::where('curriculum_id', $version->id)->sole();
        $this->assertSame('CS-305', $entry->course->code);
        $this->assertSame($version->programme->department_id, $entry->course->department_id);
        $this->assertSame(self::ASSIGNED['title'], $entry->title);
        $this->assertSame(self::ASSIGNED['description'], $entry->description);
        $this->assertSame(self::ASSIGNED['outline'], $entry->outline);
        $this->assertSame(12.5, (float) $entry->credits);
        $this->assertSame($first->id, $entry->level_id);
        $this->assertSame(3, $entry->semester_position);
        $this->assertTrue($entry->compulsory);
        $this->assertSame(
            ['code' => 'CS-305', 'fields' => self::WRITTEN],
            AuditLog::where('action', 'curriculum.pathway.assigned')->sole()->details,
        );

        $this->patch("$entries/$entry->id", self::REVISED + ['level_id' => $second->id])->assertSessionHasNoErrors();
        $entry->refresh();
        $this->assertSame(self::REVISED['title'], $entry->title);
        $this->assertSame(self::REVISED['description'], $entry->description);
        $this->assertSame(self::REVISED['outline'], $entry->outline);
        $this->assertSame(6.0, (float) $entry->credits);
        $this->assertSame($second->id, $entry->level_id);
        $this->assertSame(7, $entry->semester_position);
        $this->assertFalse($entry->compulsory);

        $update = AuditLog::where('action', 'curriculum.pathway.assignment_updated')->sole();
        $this->assertSame($actor->id, $update->actor_id);
        $this->assertSame(AuditLog::key('curriculum_courses', $entry->id), $update->subject_key);
        $this->assertSame(['fields' => self::WRITTEN], $update->details);
        $this->get("/academics/curriculum/$version->id")->assertInertia(fn (Page $page) => $page
            ->where('entries', fn ($rows) => count($rows) === 1)
            ->where('entries.0.code', 'CS-305')
            ->where('entries.0.title', self::REVISED['title'])
            ->where('entries.0.level_id', $second->id)
            ->where('entries.0.semester_position', 7));
    }

    public function test_an_incomplete_or_impossible_entry_is_refused_before_anything_is_written(): void
    {
        $this->academicUser('super_admin');
        $version = Curriculum::factory()->create();
        $entries = "/academics/curriculum/$version->id/entries";

        $this->post($entries, [])->assertSessionHasErrors(array_merge(self::WRITTEN, ['code']));
        $this->post($entries, array_replace(self::ASSIGNED, [
            'credits' => '0',
            'level_id' => 'not-a-uuid',
            'semester_position' => 0,
        ]))->assertSessionHasErrors(['credits', 'level_id', 'semester_position']);
        $this->assertDatabaseCount('curriculum_courses', 0);
        $this->assertDatabaseCount('courses', 0);
    }

    public function test_the_same_course_is_not_assigned_twice_and_cannot_be_repointed(): void
    {
        $this->academicUser('super_admin');
        $version = Curriculum::factory()->create();
        $level = AcademicLevel::factory()->create();
        $entries = "/academics/curriculum/$version->id/entries";
        $this->post($entries, self::ASSIGNED + ['level_id' => $level->id])->assertSessionHasNoErrors();
        $entry = CurriculumCourse::where('curriculum_id', $version->id)->sole();

        $this->post($entries, self::ASSIGNED + ['level_id' => $level->id])->assertSessionHasErrors('code');
        $this->patch("$entries/$entry->id", self::REVISED + ['code' => 'CS-999', 'level_id' => $level->id])
            ->assertSessionHasErrors('code');
        $this->assertSame(self::ASSIGNED['title'], $entry->refresh()->title);
        $this->assertSame(1, CurriculumCourse::where('curriculum_id', $version->id)->count());
        $this->assertDatabaseMissing('courses', ['code' => 'CS-999']);
    }

    public function test_an_entry_of_another_version_is_refused(): void
    {
        $this->academicUser('super_admin');
        $version = Curriculum::factory()->create();
        $level = AcademicLevel::factory()->create();
        $elsewhere = CurriculumCourse::factory()->create();
        $title = $elsewhere->title;

        $this->patch("/academics/curriculum/$version->id/entries/$elsewhere->id", self::REVISED + ['level_id' => $level->id])
            ->assertSessionHasErrors('entry');
        $this->assertSame($title, $elsewhere->refresh()->title);
        $this->assertDatabaseMissing('curriculum_courses', ['curriculum_id' => $version->id]);
    }
}
