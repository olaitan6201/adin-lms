<?php

namespace Tests\Feature;

use App\Enums\CurriculumStatus;
use App\Models\AcademicLevel;
use App\Models\AuditLog;
use App\Models\Curriculum;
use App\Models\CurriculumCourse;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\AcademicAccess;
use Tests\Support\BuildsCoreCompatibilityGraph;
use Tests\TestCase;

/**
 * Track B / LMS-05-01 — who and what the curriculum editor may not write.
 *
 * The gate keeps the authoring surface inside the roles that hold `curriculum.edit`, and the version itself keeps
 * the stronger rule: a version the institutional feed wrote is rewritten by `portal:hydrate` on every pass, so an
 * LMS edit to it would be lost on the next hydrate while looking committed. Both refusals arrive before any row
 * moves, so the trail stays empty.
 */
final class CurriculumEditorGuardTest extends TestCase
{
    use AcademicAccess, BuildsCoreCompatibilityGraph, RefreshDatabase;

    /** @var array<string, mixed> The editor's own fields; `code` names a course only while one is being assigned. */
    private const FIELDS = [
        'title' => 'Compiler Construction',
        'description' => 'Scanning, parsing and code generation.',
        'outline' => "Lex\nParse\nEmit",
        'credits' => '4',
        'semester_position' => 2,
        'compulsory' => true,
    ];

    /** @var array<string, mixed> A payload every rule accepts, so only the gate or the record can refuse it. */
    private const ENTRY = self::FIELDS + ['code' => 'CS-402'];

    #[Test]
    public function a_version_the_feed_writes_refuses_every_write(): void
    {
        $this->academicUser('super_admin');
        $feed = $this->pathwayVersion(CurriculumStatus::Draft);
        $entry = $this->fullAssignment($feed, true);
        $title = $entry->title;
        $level = AcademicLevel::factory()->create()->id;
        $audits = AuditLog::count();
        $base = "/academics/curriculum/$feed->id";

        $this->post("$base/entries", self::ENTRY + ['level_id' => $level])->assertSessionHasErrors('status');
        $this->patch("$base/entries/$entry->id", self::FIELDS + ['level_id' => $level])
            ->assertSessionHasErrors('status');
        $this->post("$base/entries/$entry->id/prerequisites", ['required_entry_id' => (string) Str::uuid7()])
            ->assertSessionHasErrors('status');
        $this->post("$base/fork")->assertSessionHasErrors('status');

        $this->assertSame($title, $entry->refresh()->title);
        $this->assertDatabaseMissing('courses', ['code' => 'CS-402']);
        $this->assertSame(1, Curriculum::where('programme_id', $feed->programme_id)->count());
        $this->assertSame($audits, AuditLog::count());
    }

    #[Test]
    public function a_role_without_the_editor_permission_is_refused_every_write(): void
    {
        $version = Curriculum::factory()->create();
        $entry = CurriculumCourse::factory()->create(['curriculum_id' => $version->id]);
        $other = CurriculumCourse::factory()->create(['curriculum_id' => $version->id]);
        $this->academicUser('quality_assurance_officer');
        $base = "/academics/curriculum/$version->id";
        $title = $entry->title;

        $this->post("$base/entries", self::ENTRY)->assertForbidden();
        $this->patch("$base/entries/$entry->id", self::FIELDS + ['level_id' => $entry->level_id])->assertForbidden();
        $this->post("$base/entries/$entry->id/prerequisites", ['required_entry_id' => $other->id])->assertForbidden();
        $this->post("$base/fork")->assertForbidden();

        $this->assertSame($title, $entry->refresh()->title);
        $this->assertDatabaseCount('curriculum_courses', 2);
        $this->assertDatabaseCount('prerequisites', 0);
        $this->assertSame(0, AuditLog::whereIn('action', [
            'curriculum.pathway.assigned',
            'curriculum.pathway.assignment_updated',
            'curriculum.pathway.prerequisite_added',
            'curriculum.pathway.forked',
        ])->count());
    }
}
