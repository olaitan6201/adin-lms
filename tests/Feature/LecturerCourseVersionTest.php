<?php

namespace Tests\Feature;

use App\Enums\ContentAuditAction;
use App\Models\AuditLog;
use App\Models\LearningMaterial;
use App\Models\MaterialVersion;
use App\Models\Module;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\BuildsLecturerWorkspace;
use Tests\TestCase;

final class LecturerCourseVersionTest extends TestCase
{
    use BuildsLecturerWorkspace;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
    }

    public function test_a_lecturer_appends_a_new_version_to_an_existing_resource(): void
    {
        $fixture = $this->workspaceFixture();
        $workspace = $this->openWorkspace($fixture);
        $material = LearningMaterial::query()->where('title', 'Course notes')->firstOrFail();
        MaterialVersion::forceCreate([
            'material_id' => $material->id,
            'revision' => 1,
            'body' => 'First edition of the course notes.',
            'created_at' => now()->subDay(),
            'created_by' => $fixture['user']->id,
        ]);

        $detail = $this->actingAsLecturer($fixture)->getJson($workspace['resources'][0]['detail'])->json();
        $this->assertSame(route('lecturer.courses.materials.store', [
            'offering' => $fixture['offering']->id,
            'lesson' => $material->module_id,
            'material' => $material->id,
        ], false), $detail['revision']);
        $this->assertSame('First edition of the course notes.', $detail['current']['body']);
        $this->assertNull($detail['current']['externalUrl']);

        $this->actingAsLecturer($fixture)
            ->post($detail['revision'], [
                'title' => 'Course notes',
                'body' => 'Second edition of the course notes.',
                'download_allowed' => true,
            ])
            ->assertRedirect(route('lecturer.courses.show', ['offering' => $fixture['offering']->id, 'tab' => 'resources']));

        $versions = MaterialVersion::query()
            ->where('material_id', $material->id)
            ->orderBy('revision')
            ->get();
        $this->assertSame([1, 2], $versions->pluck('revision')->all());
        $this->assertSame('Second edition of the course notes.', $versions->last()->body);

        $audit = AuditLog::query()
            ->where('actor_id', $fixture['user']->id)
            ->where('action', ContentAuditAction::MaterialRevised->value)
            ->sole();
        $this->assertSame(2, $audit->details['revision']);
        $this->assertSame('learning_materials:'.$material->id, $audit->subject_key);

        $refreshed = $this->actingAsLecturer($fixture)->getJson($workspace['resources'][0]['detail'])->json();
        $this->assertSame('Second edition of the course notes.', $refreshed['current']['body']);

        $otherModule = Module::query()
            ->where('offering_id', $fixture['offering']->id)
            ->where('position', 2)
            ->firstOrFail();
        $this->actingAsLecturer($fixture)
            ->post('/lecturer/courses/'.$fixture['offering']->id.'/'.$otherModule->id.'/materials/'.$material->id, [
                'title' => 'Course notes',
                'body' => 'Misfiled revision.',
                'download_allowed' => true,
            ])
            ->assertNotFound();

        $this->assertSame(2, MaterialVersion::query()->where('material_id', $material->id)->count());
    }

    public function test_a_lecturer_restores_a_previous_revision_as_the_current_one(): void
    {
        $fixture = $this->workspaceFixture();
        $workspace = $this->openWorkspace($fixture);
        $material = LearningMaterial::query()->where('title', 'Course notes')->firstOrFail();
        MaterialVersion::forceCreate([
            'material_id' => $material->id,
            'revision' => 1,
            'body' => 'First edition of the course notes.',
            'created_at' => now()->subDays(2),
            'created_by' => $fixture['user']->id,
        ]);
        MaterialVersion::forceCreate([
            'material_id' => $material->id,
            'revision' => 2,
            'body' => 'Second edition of the course notes.',
            'created_at' => now()->subDay(),
            'created_by' => $fixture['user']->id,
        ]);

        $detail = $this->actingAsLecturer($fixture)->getJson($workspace['resources'][0]['detail'])->json();
        $restore = $detail['revisions'][1]['restore'];
        $this->assertNull($detail['revisions'][0]['restore']);
        $this->assertSame(route('lecturer.courses.materials.restore', [
            'offering' => $fixture['offering']->id,
            'lesson' => $material->module_id,
            'material' => $material->id,
            'version' => MaterialVersion::query()
                ->where('material_id', $material->id)
                ->where('revision', 1)
                ->value('id'),
        ], false), $restore);

        $other = Module::query()
            ->where('offering_id', $fixture['offering']->id)
            ->where('position', 2)
            ->firstOrFail();
        $foreignMaterial = LearningMaterial::forceCreate([
            'module_id' => $other->id,
            'title' => 'Foreign resource',
            'download_allowed' => true,
        ]);
        $foreign = MaterialVersion::forceCreate([
            'material_id' => $foreignMaterial->id,
            'revision' => 1,
            'body' => 'Foreign body.',
            'created_at' => now(),
            'created_by' => $fixture['user']->id,
        ]);

        $this->actingAsLecturer($fixture)
            ->post(route('lecturer.courses.materials.restore', [
                'offering' => $fixture['offering']->id,
                'lesson' => $material->module_id,
                'material' => $material->id,
                'version' => $foreign->id,
            ]))
            ->assertNotFound();
        $this->withSession(['security.mfa_user' => $fixture['stranger']->id])
            ->actingAs($fixture['stranger']->fresh())
            ->post($restore)
            ->assertForbidden();

        $this->actingAsLecturer($fixture)
            ->post($restore)
            ->assertRedirect(route('lecturer.courses.show', ['offering' => $fixture['offering']->id, 'tab' => 'resources']));

        $versions = MaterialVersion::query()
            ->where('material_id', $material->id)
            ->orderBy('revision')
            ->get();
        $this->assertSame([1, 2, 3], $versions->pluck('revision')->all());
        $this->assertSame('First edition of the course notes.', $versions->last()->body);

        $audit = AuditLog::query()
            ->where('action', ContentAuditAction::MaterialRestored->value)
            ->sole();
        $this->assertSame(3, $audit->details['revision']);
        $this->assertSame(1, $audit->details['restored_from']);
        $this->assertSame('learning_materials:'.$material->id, $audit->subject_key);
    }

    /** @param  array{user: User}  $fixture */
    private function actingAsLecturer(array $fixture): static
    {
        return $this->withSession(['security.mfa_user' => $fixture['user']->id])
            ->actingAs($fixture['user']->fresh());
    }
}
