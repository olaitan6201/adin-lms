<?php

namespace Tests\Feature\Admin;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Support\AcademicAccess;
use Tests\Support\BuildsContentDesk;
use Tests\TestCase;

final class ContentDeskTest extends TestCase
{
    use AcademicAccess, BuildsContentDesk, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedContentDesk();
    }

    public function test_the_permission_boundary_gates_the_whole_desk(): void
    {
        $this->academicUser('ict_admin');
        $this->get('/admin/content')->assertForbidden();
        $this->getJson('/admin/content/offerings?q=CSC')->assertForbidden();
        $this->getJson("/admin/content/{$this->offering->id}/lessons?q=Getting")->assertForbidden();
        $this->getJson("/admin/content/resource/{$this->material->id}")->assertForbidden();
        $this->patch("/admin/content/{$this->offering->id}/materials/{$this->material->id}/access", ['download_allowed' => false])
            ->assertForbidden();
    }

    public function test_the_desk_renders_without_an_offering_and_lists_the_routes(): void
    {
        $this->academicUser();

        $this->get('/admin/content')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('Admin/Content')
            ->where('offering', null)
            ->has('modules', 0)
            ->has('resources', 0)
            ->has('checks', 9)
            ->where('counts.lessons', 0)
            ->where('counts.resources', 0)
            ->where('defaults.position', 1)
            ->where('routes.page', '/admin/content')
            ->where('routes.offerings', '/admin/content/offerings')
            ->where('routes.lessons', null)
            ->where('routes.addLesson', null));
    }

    public function test_the_desk_reads_the_real_lesson_and_resource_registers(): void
    {
        $this->academicUser();

        $this->get('/admin/content?offering=DEMO-CSC101-2026-1')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('offering.reference', 'DEMO-CSC101-2026-1')
                ->where('offering.title', 'DEMO-CSC101 · Introduction to Computing')
                ->where('offering.delivery', 'blended')
                ->where('offering.lecturers', ['DEMO-L1'])
                ->where('modules.0.order', 1)
                ->where('modules.0.title', 'Getting started: Introduction to Computing')
                ->where('modules.0.kind', 'chapter')
                ->where('modules.0.items', 1)
                ->where('modules.0.completion', 0)
                ->where('modules.0.state', 'published')
                ->where('modules.0.published', true)
                ->where('modules.0.update', "/admin/content/{$this->offering->id}/lessons/{$this->lesson->id}")
                ->where('modules.0.materials', "/admin/content/{$this->offering->id}/{$this->lesson->id}/materials")
                ->where('resources.0.title', 'First reading')
                ->where('resources.0.lesson', 'Getting started: Introduction to Computing')
                ->where('resources.0.type', 'Text')
                ->where('resources.0.version', 'v1')
                ->where('resources.0.revisions', 1)
                ->where('resources.0.state', 'published')
                ->where('resources.0.detail', "/admin/content/resource/{$this->material->id}")
                ->where('counts.lessons', 1)
                ->where('counts.published', 1)
                ->where('counts.revisions', 1)
                ->where('routes.lessons', "/admin/content/{$this->offering->id}/lessons")
                ->where('routes.addLesson', "/admin/content/{$this->offering->id}/lessons"));
    }

    public function test_an_offering_without_content_and_an_unknown_reference_resolve_as_expected(): void
    {
        $this->academicUser();

        $this->get('/admin/content?offering=DEMO-CSC101-2026-2')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('offering.reference', 'DEMO-CSC101-2026-2')
                ->has('modules', 0)
                ->has('resources', 0));

        $this->get('/admin/content?offering=DEMO-MISSING')->assertNotFound();
    }
}
