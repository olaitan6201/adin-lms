<?php

namespace Tests\Feature;

use App\Models\MaterialVersion;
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
        $url = $this->storeUrl($session);

        $this->post($url, [...$this->draft(), 'recordingMaterialId' => $material->id])
            ->assertSessionHasNoErrors()->assertRedirect($this->deskUrl());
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

        $this->post($this->storeUrl($session), [
            ...$this->draft(), 'recordingMaterialId' => $this->material($other)->id,
        ])->assertSessionHasErrors('recordingMaterialId');

        $this->assertSame($before, $session->fresh()->getRawOriginal());
    }

    public function test_delivery_authority_alone_cannot_associate_content(): void
    {
        $this->deliveryOnlyUser();
        $material = $this->material();
        $session = $this->classSession();
        $before = $material->fresh()->getRawOriginal();

        $this->post($this->storeUrl($session), [
            ...$this->draft(), 'recordingMaterialId' => $material->id,
        ])->assertForbidden();

        $this->assertNull($session->fresh()->recording_material_id);
        $this->assertSame($before, $material->fresh()->getRawOriginal());
    }

    public function test_archive_exposes_a_real_resource_and_truthful_transcript(): void
    {
        $this->academicUser();
        $material = $this->material();
        $this->materialClass($material);
        MaterialVersion::where('material_id', $material->id)->update(['transcript' => null]);

        $response = $this->get($this->deskUrl())->assertOk()->assertInertia(fn (Page $page) => $page
            ->where('archive.recordings.0.id', $material->id)
            ->where('archive.recordings.0.transcript', null)
            ->missing('archive.recordings.0.attachmentUrl')
            ->missing('archive.recordings.0.modules'));

        $recording = $response->inertiaProps('archive.recordings.0');
        $this->assertStringContainsString("/admin/content/{$this->offering->id}?", $recording['resourceUrl']);
        $this->assertStringContainsString('tab=resources', $recording['resourceUrl']);
        $this->assertStringContainsString("module={$material->module_id}", $recording['resourceUrl']);
        $this->get($recording['resourceUrl'])->assertOk();
    }

    public function test_recording_lookup_returns_only_resources_from_the_session_offering_and_is_not_cached(): void
    {
        $this->academicUser();
        $this->classSession();
        $lookup = $this->get($this->deskUrl())->assertOk()->inertiaProps('sessions.0.recordingLookup');
        $this->assertIsString($lookup);

        $this->getJson($lookup.'?q=F')->assertOk()->assertExactJson(['options' => []]);
        $response = $this->getJson($lookup.'?q=First')->assertOk()->assertExactJson([
            'options' => [['value' => $this->material()->id, 'label' => 'First reading']],
        ]);

        $this->assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'));
    }
}
