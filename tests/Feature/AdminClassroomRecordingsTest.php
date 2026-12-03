<?php

namespace Tests\Feature;

use App\Models\MaterialVersion;
use App\Models\Module;
use App\Models\Offering;
use Inertia\Testing\AssertableInertia as Page;
use Tests\Support\ClassroomTestCase;

final class AdminClassroomRecordingsTest extends ClassroomTestCase
{
    public function test_a_session_can_associate_and_explicitly_remove_a_same_offering_resource(): void
    {
        $this->academicUser();
        $session = $this->classSession();
        $material = $this->material();
        $url = route('admin.classroom.store', $session);

        $this->post($url, [...$this->draft(), 'recordingMaterialId' => $material->id])
            ->assertSessionHasNoErrors()->assertRedirect('/admin/classroom');
        $this->assertSame($material->id, $session->fresh()->recording_material_id);
        $this->post($url, [...$this->draft(), 'recordingMaterialId' => null])->assertSessionHasNoErrors();
        $this->assertNull($session->fresh()->recording_material_id);
        $this->assertModelExists($material);
    }

    public function test_a_cross_offering_recording_association_is_rejected_without_changing_the_session(): void
    {
        $this->academicUser();
        $session = $this->classSession();
        $before = $session->fresh()->getRawOriginal();
        $other = Offering::whereExternalOfferingId('DEMO-CSC102-2026-1')->sole();

        $this->post(route('admin.classroom.store', $session), [
            ...$this->draft(), 'recordingMaterialId' => $this->material($other)->id,
        ])->assertSessionHasErrors('recordingMaterialId');

        $this->assertSame($before, $session->fresh()->getRawOriginal());
    }

    public function test_delivery_authority_alone_cannot_associate_or_attach_content(): void
    {
        $this->deliveryOnlyUser();
        $material = $this->material();
        $session = $this->classSession();
        $before = $material->fresh()->getRawOriginal();

        $this->post(route('admin.classroom.store', $session), [
            ...$this->draft(), 'recordingMaterialId' => $material->id,
        ])->assertForbidden();
        $this->post("/admin/classroom/recordings/{$material->id}/attach", [
            'moduleId' => $material->module_id, 'name' => 'Unauthorized rename',
        ])->assertForbidden();

        $this->assertNull($session->fresh()->recording_material_id);
        $this->assertSame($before, $material->fresh()->getRawOriginal());
    }

    public function test_archive_exposes_a_real_resource_and_truthful_transcript_with_same_offering_modules(): void
    {
        $this->academicUser();
        $material = $this->material();
        $this->materialClass($material);
        $module = Module::factory()->create(['offering_id' => $this->offering->id, 'position' => 2]);
        MaterialVersion::where('material_id', $material->id)->update(['transcript' => null]);

        $response = $this->get('/admin/classroom')->assertOk()->assertInertia(fn (Page $page) => $page
            ->where('archive.recordings.0.id', $material->id)
            ->where('archive.recordings.0.transcript', null)
            ->where('archive.recordings.0.moduleId', $material->module_id)
            ->has('archive.recordings.0.modules', 2));

        $recording = $response->inertiaProps('archive.recordings.0');
        $this->assertEqualsCanonicalizing([$material->module_id, $module->id], array_column($recording['modules'], 'id'));
        $this->assertStringContainsString("/admin/content/{$this->offering->id}?", $recording['resourceUrl']);
        $this->assertStringContainsString('tab=resources', $recording['resourceUrl']);
        $this->assertStringContainsString("module={$material->module_id}", $recording['resourceUrl']);
        $this->get($recording['resourceUrl'])->assertOk();
        $this->assertSame("/admin/classroom/recordings/{$material->id}/attach", $recording['attachmentUrl']);
    }

    public function test_recording_lookup_returns_only_resources_from_the_session_offering_and_is_not_cached(): void
    {
        $this->academicUser();
        $this->classSession();
        $lookup = $this->get('/admin/classroom')->assertOk()->inertiaProps('sessions.0.recordingLookup');
        $this->assertIsString($lookup);

        $this->getJson($lookup.'?q=F')->assertOk()->assertExactJson(['options' => []]);
        $response = $this->getJson($lookup.'?q=First')->assertOk()->assertExactJson([
            'options' => [['value' => $this->material()->id, 'label' => 'First reading']],
        ]);

        $this->assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'));
    }

    public function test_attaching_renames_and_moves_the_material_without_publishing_or_replacing_versions(): void
    {
        $this->academicUser();
        $material = $this->material();
        $material->forceFill(['restrictions' => ['restricted'], 'download_allowed' => false])->save();
        $session = $this->materialClass($material);
        $target = Module::factory()->create([
            'offering_id' => $this->offering->id, 'position' => 2, 'kind' => 'draft:chapter',
        ]);
        $versions = MaterialVersion::where('material_id', $material->id)->get()->toArray();

        $this->from('/admin/classroom')->post("/admin/classroom/recordings/{$material->id}/attach", [
            'moduleId' => $target->id, 'name' => 'Seminar replay',
        ])->assertSessionHasNoErrors()->assertRedirect('/admin/classroom');

        $this->assertDatabaseHas('learning_materials', ['id' => $material->id, 'module_id' => $target->id, 'title' => 'Seminar replay']);
        $this->assertSame(['restricted'], $material->fresh()->restrictions);
        $this->assertFalse($material->fresh()->download_allowed);
        $this->assertSame('draft:chapter', $target->fresh()->kind);
        $this->assertSame($versions, MaterialVersion::where('material_id', $material->id)->get()->toArray());
        $this->assertSame($material->id, $session->fresh()->recording_material_id);
    }

    public function test_cross_offering_attachment_and_invalid_name_leave_material_unchanged(): void
    {
        $this->academicUser();
        $material = $this->material();
        $this->materialClass($material);
        $before = $material->getRawOriginal();
        $other = Module::where('offering_id', '!=', $this->offering->id)->firstOrFail();
        $url = "/admin/classroom/recordings/{$material->id}/attach";

        $this->post($url, ['moduleId' => $other->id, 'name' => 'Wrong course'])->assertSessionHasErrors('moduleId');
        $this->post($url, ['moduleId' => $material->module_id, 'name' => str_repeat('x', 121)])
            ->assertSessionHasErrors('name');

        $this->assertSame($before, $material->fresh()->getRawOriginal());
    }
}
