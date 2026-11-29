<?php

namespace Tests\Feature\Admin;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\Support\AcademicAccess;
use Tests\Support\BuildsContentDesk;
use Tests\TestCase;

final class ContentDeskLookupsTest extends TestCase
{
    use AcademicAccess, BuildsContentDesk, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedContentDesk();
    }

    public function test_the_offering_lookup_matches_scoped_rows_and_enforces_the_query_floor(): void
    {
        $this->academicUser();

        $lookup = $this->getJson('/admin/content/offerings?q=CSC101');
        $lookup->assertOk()
            ->assertJsonCount(2, 'options')
            ->assertJsonPath('options.0.value', 'DEMO-CSC101-2026-1')
            ->assertJsonPath('options.0.label', 'DEMO-CSC101 · Introduction to Computing');
        $this->assertStringContainsString('no-store', (string) $lookup->headers->get('Cache-Control'));
        $this->assertStringContainsString('private', (string) $lookup->headers->get('Cache-Control'));

        $this->getJson('/admin/content/offerings?q=C')->assertOk()->assertJsonCount(0, 'options');
        $this->getJson('/admin/content/offerings')->assertOk()->assertJsonCount(0, 'options');
        $this->getJson('/admin/content/offerings?q='.str_repeat('x', 192))->assertStatus(422);
    }

    public function test_the_lesson_lookup_is_scoped_to_the_offering_and_404s_on_a_bad_reference(): void
    {
        $this->academicUser();

        $this->getJson("/admin/content/{$this->offering->id}/lessons?q=Getting")
            ->assertOk()
            ->assertJsonCount(1, 'options')
            ->assertJsonPath('options.0.value', $this->lesson->id)
            ->assertJsonPath('options.0.label', 'Getting started: Introduction to Computing');

        $this->getJson("/admin/content/{$this->offering->id}/lessons?q=G")->assertOk()->assertJsonCount(0, 'options');
        $this->getJson('/admin/content/'.Str::uuid()->toString().'/lessons?q=Getting')->assertNotFound();
    }

    public function test_the_resource_detail_reads_versions_and_access_for_the_drawer(): void
    {
        $this->academicUser();

        $this->getJson("/admin/content/resource/{$this->material->id}")
            ->assertOk()
            ->assertJsonPath('id', $this->material->id)
            ->assertJsonPath('title', 'First reading')
            ->assertJsonPath('state', 'published')
            ->assertJsonPath('access.downloadAllowed', true)
            ->assertJsonPath('revisions.0.revision', 1)
            ->assertJsonPath('revisions.0.link', null)
            ->assertJsonPath('update', "/admin/content/{$this->offering->id}/materials/{$this->material->id}/access");

        $this->getJson('/admin/content/resource/'.Str::uuid()->toString())->assertNotFound();
    }

    public function test_a_version_without_a_validated_file_does_not_stream(): void
    {
        $this->academicUser();

        $this->get("/admin/content/{$this->offering->id}/{$this->version->id}/download")->assertNotFound();
        $this->get("/admin/content/{$this->empty->id}/{$this->version->id}/download")->assertNotFound();
    }
}
