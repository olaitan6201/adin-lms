<?php

namespace Tests\Feature;

use App\Enums\ContentAuditAction;
use App\Models\AuditLog;
use App\Models\LearningMaterial;
use App\Models\Module;
use App\Models\Offering;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;
use Tests\Support\BuildsLecturerWorkspace;
use Tests\TestCase;

final class LecturerCourseContentTest extends TestCase
{
    use BuildsLecturerWorkspace;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
    }

    public function test_module_and_resource_details_are_scoped_to_the_allocation(): void
    {
        $fixture = $this->workspaceFixture();
        $workspace = $this->openWorkspace($fixture);

        $this->actingAsLecturer($fixture)
            ->getJson($workspace['content'][0]['edit'])
            ->assertOk()
            ->assertJsonPath('title', 'Week 1 foundations')
            ->assertJsonPath('update', $workspace['content'][0]['update']);

        $material = LearningMaterial::query()->firstOrFail();
        $this->actingAsLecturer($fixture)
            ->getJson($workspace['resources'][0]['detail'])
            ->assertOk()
            ->assertJsonPath('id', $material->id)
            ->assertJsonPath('update', route('lecturer.courses.materials.access', ['offering' => $fixture['offering']->id, 'material' => $material->id], false));

        $this->actingAsLecturer($fixture)->getJson('/lecturer/courses/'.$fixture['offering']->id.'/lessons/'.$material->id)
            ->assertNotFound();
        $this->actingAsStranger($fixture)->getJson($workspace['content'][0]['edit'])->assertForbidden();
    }

    public function test_a_lecturer_creates_and_updates_modules_in_their_offering(): void
    {
        $fixture = $this->workspaceFixture();
        $workspace = $this->openWorkspace($fixture);

        $this->actingAsLecturer($fixture)
            ->post($workspace['links']['addLesson'], [
                'title' => 'Week 3 revision',
                'position' => 3,
                'published' => false,
                'body' => 'Revise the earlier weeks.',
            ])
            ->assertRedirect(route('lecturer.courses.show', ['offering' => $fixture['offering']->id, 'tab' => 'content']));

        $created = Module::query()->where('offering_id', $fixture['offering']->id)->where('position', 3)->firstOrFail();
        $this->assertSame('Week 3 revision', $created->title);
        $this->assertStringStartsWith('draft:', (string) $created->kind);

        $this->actingAsLecturer($fixture)
            ->post($workspace['content'][0]['update'], [
                'title' => 'Week 1 revised',
                'position' => 1,
                'published' => true,
                'activity_type' => 'lecture',
                'body' => 'Updated objectives.',
            ])
            ->assertRedirect(route('lecturer.courses.show', ['offering' => $fixture['offering']->id, 'tab' => 'content']));

        $updated = Module::query()->findOrFail($workspace['content'][0]['id']);
        $this->assertSame('Week 1 revised', $updated->title);
        $this->assertSame('lecture', $updated->activity_type?->value);

        $this->actingAsLecturer($fixture)
            ->post($workspace['content'][0]['update'], [
                'title' => 'Week 1 revised',
                'position' => 1,
                'published' => true,
                'activity_type' => null,
            ])
            ->assertRedirect(route('lecturer.courses.show', ['offering' => $fixture['offering']->id, 'tab' => 'content']));
        $this->assertNull(Module::query()->findOrFail($workspace['content'][0]['id'])->activity_type);

        $saves = AuditLog::query()
            ->where('actor_id', $fixture['user']->id)
            ->where('action', ContentAuditAction::LessonSaved->value);
        $this->assertSame(3, (clone $saves)->count());
        $this->assertSame(2, (clone $saves)->where('subject_key', AuditLog::subject($updated))->count());

        $this->actingAsStranger($fixture)
            ->post($workspace['links']['addLesson'], ['title' => 'Intrusion', 'position' => 9, 'published' => true])
            ->assertForbidden();
    }

    public function test_resources_are_uploaded_and_their_access_updated_on_the_lecturer_routes(): void
    {
        $fixture = $this->workspaceFixture();
        $workspace = $this->openWorkspace($fixture);

        $this->actingAsLecturer($fixture)
            ->post($workspace['content'][0]['materials'], [
                'title' => 'Week 1 slides',
                'body' => 'Slides covering the foundations.',
                'download_allowed' => true,
            ])
            ->assertRedirect(route('lecturer.courses.show', ['offering' => $fixture['offering']->id, 'tab' => 'resources']));

        $added = LearningMaterial::query()->where('title', 'Week 1 slides')->firstOrFail();
        $this->assertSame($workspace['content'][0]['id'], $added->module_id);
        $this->assertSame(2, LearningMaterial::query()->count());

        $detail = $this->actingAsLecturer($fixture)->getJson($workspace['resources'][0]['detail'])->json();
        $this->actingAsLecturer($fixture)
            ->patch($detail['update'], ['download_allowed' => false])
            ->assertRedirect(route('lecturer.courses.show', ['offering' => $fixture['offering']->id, 'tab' => 'resources']));

        $this->assertFalse((bool) LearningMaterial::query()->findOrFail($detail['id'])->download_allowed);

        $this->assertSame(1, AuditLog::query()
            ->where('actor_id', $fixture['user']->id)
            ->where('action', ContentAuditAction::MaterialRevised->value)
            ->count());
        $this->assertSame(1, AuditLog::query()
            ->where('actor_id', $fixture['user']->id)
            ->where('action', ContentAuditAction::AccessUpdated->value)
            ->where('subject_key', AuditLog::key('learning_materials', $detail['id']))
            ->count());
    }

    public function test_content_writes_outside_the_offering_are_not_found(): void
    {
        $fixture = $this->workspaceFixture();
        $other = Offering::query()
            ->whereHas('curriculumCourse.course', fn ($query) => $query->where('code', 'CRS102'))
            ->firstOrFail();
        $foreign = Module::forceCreate([
            'offering_id' => $other->id,
            'position' => 1,
            'title' => 'Another course module',
            'kind' => 'weekly',
        ]);
        $material = LearningMaterial::forceCreate([
            'module_id' => $foreign->id,
            'title' => 'Another course file',
            'download_allowed' => true,
        ]);

        $this->actingAsLecturer($fixture)
            ->post('/lecturer/courses/'.$fixture['offering']->id.'/'.$foreign->id.'/materials', [
                'title' => 'Wrong course upload',
                'body' => 'Body.',
                'download_allowed' => true,
            ])
            ->assertNotFound();
        $this->actingAsLecturer($fixture)
            ->post('/lecturer/courses/'.$fixture['offering']->id.'/lessons/'.$foreign->id, [
                'title' => 'Wrong course lesson',
                'position' => 3,
                'published' => true,
            ])
            ->assertNotFound();
        $this->actingAsLecturer($fixture)
            ->getJson('/lecturer/courses/'.$fixture['offering']->id.'/resources/'.$material->id)
            ->assertNotFound();
        $this->actingAsLecturer($fixture)
            ->patch('/lecturer/courses/'.$fixture['offering']->id.'/materials/'.$material->id.'/access', ['download_allowed' => false])
            ->assertNotFound();
    }

    public function test_the_full_roster_page_lists_every_registered_student(): void
    {
        $fixture = $this->workspaceFixture();

        $this->actingAsLecturer($fixture)
            ->get(route('lecturer.courses.roster', $fixture['offering']))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $inertia) => $inertia
                ->component('Lecturer/CourseRoster')
                ->where('title', 'Algorithmic Thinking')
                ->where('roster.total', 4)
                ->has('roster.rows', 4)
                ->where('roster.rows.0.matric', 'CRS/002'));

        $this->actingAsStranger($fixture)
            ->get(route('lecturer.courses.roster', $fixture['offering']))
            ->assertForbidden();
    }

    /** @param  array{user: User}  $fixture */
    private function actingAsLecturer(array $fixture): static
    {
        return $this->withSession(['security.mfa_user' => $fixture['user']->id])
            ->actingAs($fixture['user']->fresh());
    }

    /** @param  array{stranger: User}  $fixture */
    private function actingAsStranger(array $fixture): static
    {
        return $this->withSession(['security.mfa_user' => $fixture['stranger']->id])
            ->actingAs($fixture['stranger']->fresh());
    }
}
