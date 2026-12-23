<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Curriculum;
use App\Models\CurriculumCourse;
use App\Models\Prerequisite;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Page;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\AcademicAccess;
use Tests\TestCase;

/**
 * Track B / LMS-05-01 — the prerequisite register wired to the HTTP boundary.
 *
 * `CurriculumPrerequisites` had no caller before this route, so its cycle walk was unreachable: an officer could
 * not record that a course needs another, and a chain that returned on itself could not be refused at all. A
 * course required of itself is refused by the request, where the message can name the field; the longer chains are
 * refused by the walk, which is the only place that can see them.
 */
final class CurriculumPrerequisiteWritesTest extends TestCase
{
    use AcademicAccess, RefreshDatabase;

    #[Test]
    public function a_required_course_is_recorded_once_and_reaches_the_register(): void
    {
        $actor = $this->academicUser('super_admin');
        $version = Curriculum::factory()->create();
        [$core, $advanced] = $this->assign($version);
        $door = "/academics/curriculum/$version->id/entries/$advanced->id/prerequisites";

        $this->post($door, ['required_entry_id' => $core->id])->assertSessionHasNoErrors()->assertRedirect();
        $this->assertSame(
            [$core->course_id],
            Prerequisite::where('curriculum_course_id', $advanced->id)->pluck('required_course_id')->all(),
        );

        $this->post($door, ['required_entry_id' => $core->id])->assertSessionHasNoErrors();
        $this->assertSame(1, Prerequisite::count());

        $audit = AuditLog::where('action', 'curriculum.pathway.prerequisite_added')->sole();
        $this->assertSame($actor->id, $audit->actor_id);
        $this->assertSame(AuditLog::key('curriculum_courses', $advanced->id), $audit->subject_key);
        $this->assertSame($core->course->code, $audit->details['required']);

        $this->get("/academics/curriculum/$version->id")->assertInertia(fn (Page $page) => $page
            ->where('prerequisites', fn ($rows) => count($rows) === 1)
            ->where('prerequisites.0.curriculum_course_id', $advanced->id)
            ->where('prerequisites.0.required_course_id', $core->course_id));
    }

    #[Test]
    public function a_course_cannot_be_required_of_itself(): void
    {
        $this->academicUser('super_admin');
        $version = Curriculum::factory()->create();
        [, $advanced] = $this->assign($version);

        $this->post("/academics/curriculum/$version->id/entries/$advanced->id/prerequisites", [
            'required_entry_id' => $advanced->id,
        ])->assertSessionHasErrors('required_entry_id');
        $this->assertDatabaseCount('prerequisites', 0);
        $this->assertSame(0, AuditLog::where('action', 'curriculum.pathway.prerequisite_added')->count());
    }

    #[Test]
    public function a_prerequisite_chain_that_returns_to_the_course_is_refused(): void
    {
        $this->academicUser('super_admin');
        $version = Curriculum::factory()->create();
        [$first, $second, $third] = $this->assign($version, 3);
        $this->require($version, $first, $second->id);
        $this->require($version, $second, $third->id);

        $this->post($this->door($version, $third), ['required_entry_id' => $first->id])
            ->assertSessionHasErrors('required_entry_id');
        $this->assertSame(2, Prerequisite::count());
    }

    #[Test]
    public function a_course_outside_the_version_cannot_be_required(): void
    {
        $this->academicUser('super_admin');
        $version = Curriculum::factory()->create();
        [, $advanced] = $this->assign($version);
        $elsewhere = CurriculumCourse::factory()->create();

        $this->post($this->door($version, $advanced), ['required_entry_id' => $elsewhere->id])
            ->assertSessionHasErrors('required_entry_id');
        $this->post($this->door($version, $advanced), ['required_entry_id' => CurriculumCourse::factory()->create()->id])
            ->assertSessionHasErrors('required_entry_id');
        $this->assertDatabaseCount('prerequisites', 0);
    }

    /**
     * @return list<CurriculumCourse>
     */
    private function assign(Curriculum $version, int $count = 2): array
    {
        return collect(range(1, $count))
            ->map(fn (): CurriculumCourse => CurriculumCourse::factory()->create(['curriculum_id' => $version->id]))
            ->all();
    }

    private function door(Curriculum $version, CurriculumCourse $entry): string
    {
        return "/academics/curriculum/$version->id/entries/$entry->id/prerequisites";
    }

    private function require(Curriculum $version, CurriculumCourse $entry, string $required): void
    {
        $this->post($this->door($version, $entry), ['required_entry_id' => $required])->assertSessionHasNoErrors();
    }
}
