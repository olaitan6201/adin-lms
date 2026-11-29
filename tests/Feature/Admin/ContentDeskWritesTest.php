<?php

namespace Tests\Feature\Admin;

use App\Enums\ContentAuditAction;
use App\Models\Module;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\AcademicAccess;
use Tests\Support\BuildsContentDesk;
use Tests\TestCase;

final class ContentDeskWritesTest extends TestCase
{
    use AcademicAccess, BuildsContentDesk, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedContentDesk();
    }

    public function test_withdrawing_download_persists_and_audits_the_resource(): void
    {
        $this->academicUser();
        $this->assertTrue((bool) $this->material->download_allowed);

        $this->patch("/admin/content/{$this->offering->id}/materials/{$this->material->id}/access", [
            'download_allowed' => false,
        ])->assertRedirect('/admin/content?offering=DEMO-CSC101-2026-1');

        $this->assertFalse((bool) $this->material->fresh()->download_allowed);
        $this->assertDatabaseHas('audit_logs', [
            'action' => ContentAuditAction::AccessUpdated->value,
            'subject_key' => 'learning_materials:'.$this->material->id,
        ]);

        $this->patch("/admin/content/{$this->empty->id}/materials/{$this->material->id}/access", ['download_allowed' => true])
            ->assertNotFound();
        $this->patch("/admin/content/{$this->offering->id}/materials/{$this->material->id}/access", [])
            ->assertSessionHasErrors('download_allowed');
    }

    public function test_saving_a_lesson_persists_a_module_and_audits_it(): void
    {
        $this->academicUser();
        $this->assertSame(0, Module::where('offering_id', $this->empty->id)->count());

        $this->post("/admin/content/{$this->empty->id}/lessons", [
            'title' => 'Week one seminar',
            'kind' => 'topic',
            'published' => true,
            'position' => 1,
        ])->assertRedirect('/admin/content?offering=DEMO-CSC101-2026-2');

        $saved = Module::where('offering_id', $this->empty->id)->where('position', 1)->firstOrFail();
        $this->assertSame('Week one seminar', $saved->title);
        $this->assertDatabaseHas('audit_logs', [
            'action' => ContentAuditAction::LessonSaved->value,
            'subject_key' => 'modules:'.$saved->id,
        ]);

        $this->post("/admin/content/{$this->empty->id}/lessons/{$saved->id}", [
            'title' => 'Week one seminar edited',
            'kind' => 'topic',
            'published' => false,
            'position' => 1,
        ])->assertRedirect('/admin/content?offering=DEMO-CSC101-2026-2');
        $this->assertSame('draft:topic', $saved->fresh()->kind);
    }
}
