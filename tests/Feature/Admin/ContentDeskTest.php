<?php

namespace Tests\Feature\Admin;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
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
        $this->get("/admin/content/{$this->offering->id}")->assertRedirect(route('login'));

        $this->academicUser('ict_admin');
        $this->get("/admin/content/{$this->offering->id}")->assertForbidden();
        $this->getJson("/admin/content/{$this->offering->id}/lessons?q=Getting")->assertForbidden();
        $this->getJson("/admin/content/resource/{$this->material->id}")->assertForbidden();
        $this->patch("/admin/content/{$this->offering->id}/materials/{$this->material->id}/access", ['download_allowed' => false])
            ->assertForbidden();
    }

    public function test_the_desk_requires_a_known_offering_on_the_path(): void
    {
        $this->academicUser();

        $this->get('/admin/content')->assertNotFound();
        $this->get('/admin/content/DEMO-MISSING')->assertNotFound();
        $this->get('/admin/content/'.Str::uuid()->toString())->assertNotFound();

        $this->get("/admin/content/{$this->offering->id}")->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('Admin/Content')
            ->where('topbarTitle', 'Content library')
            ->where('routes.page', "/admin/content/{$this->offering->id}")
            ->where('routes.report', "/admin/content/{$this->offering->id}/report")
            ->where('routes.allowList', '/admin/content/upload'));
    }

    public function test_the_desk_reads_the_real_lesson_and_resource_registers(): void
    {
        $this->academicUser();

        $this->get("/admin/content/{$this->offering->id}")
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
                ->where('resources.0.module', $this->lesson->id)
                ->where('resources.0.type', 'Text')
                ->where('resources.0.version', 'v1')
                ->where('resources.0.revisions', 1)
                ->where('resources.0.state', 'published')
                ->where('resources.0.detail', "/admin/content/resource/{$this->material->id}")
                ->where('counts.lessons', 1)
                ->where('counts.published', 1)
                ->where('counts.revisions', 1)
                ->has('checks', 17)
                ->where('checks.0.label', 'Course overview')
                ->where('checks.0.value', 'Linked to the catalogue course')
                ->where('checks.10.label', 'Chapter manuscripts')
                ->where('checks.10.value', '0 of 1 drafted')
                ->where('checks.14.label', 'Activities')
                ->where('checks.14.value', '0 activities')
                ->where('checks.15.label', 'Quizzes')
                ->where('checks.15.value', '0 quizzes')
                ->where('checks.16.label', 'Summary and references')
                ->where('routes.lessons', "/admin/content/{$this->offering->id}/lessons")
                ->where('routes.addLesson', "/admin/content/{$this->offering->id}/lessons"));
    }

    public function test_the_content_report_streams_the_module_and_resource_registers(): void
    {
        $this->academicUser();

        $response = $this->get("/admin/content/{$this->offering->id}/report");
        $response->assertOk()->assertHeader('Content-Type', 'text/csv; charset=UTF-8');
        $body = $response->streamedContent();
        $this->assertStringContainsString('Section,Week,Title,Format,State,Progress,Detail', $body);
        $this->assertStringContainsString('Module,1,"Getting started: Introduction to Computing",chapter,published,0%,"1 learning items"', $body);
        $this->assertStringContainsString('Resource,"Getting started: Introduction to Computing","First reading",Text,published,v1,', $body);

        $this->get('/admin/content/'.Str::uuid()->toString().'/report')->assertNotFound();
    }

    public function test_an_offering_without_content_reads_an_empty_register(): void
    {
        $this->academicUser();

        $this->get("/admin/content/{$this->empty->id}")
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('offering.reference', 'DEMO-CSC101-2026-2')
                ->has('modules', 0)
                ->has('resources', 0)
                ->where('defaults.position', 1));
    }
}
