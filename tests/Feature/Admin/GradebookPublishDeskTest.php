<?php

namespace Tests\Feature\Admin;

use App\Models\GradebookPublication;
use Inertia\Testing\AssertableInertia as Page;
use Tests\Feature\Assessment\GradebookPublishCase;

class GradebookPublishDeskTest extends GradebookPublishCase
{
    private const ENDPOINT = '/admin/gradebook/publish';

    public function test_the_desk_header_reports_the_release_state_for_the_selected_course(): void
    {
        $this->setupItems(['manual']);
        $this->markAndCompute($this->member);
        $this->as($this->officer)->get('/admin/gradebook?offering='.$this->offering->id)
            ->assertOk()
            ->assertInertia(fn (Page $page) => $page
                ->where('release.state', 'awaiting_approval')
                ->where('release.awaiting', 1)
                ->where('release.published', null));
        $this->approve($this->member->id);

        $this->as($this->officer)->get('/admin/gradebook?offering='.$this->offering->id)
            ->assertOk()
            ->assertInertia(fn (Page $page) => $page
                ->where('release.state', 'ready')
                ->where('release.unreleased', 1)
                ->where('routes.publish', self::ENDPOINT));
    }

    public function test_an_officer_publishes_the_whole_sheet_from_the_desk(): void
    {
        $this->setupItems(['manual']);
        $this->markAndCompute($this->member);
        $this->approve($this->member->id);

        $this->as($this->officer)->post(self::ENDPOINT, ['offering' => $this->offering->id])
            ->assertRedirect('/admin/gradebook?offering='.$this->offering->id)
            ->assertSessionHas('status');
        $this->assertSame(1, GradebookPublication::count());
        $this->as($this->officer)->get('/admin/gradebook?offering='.$this->offering->id)
            ->assertInertia(fn (Page $page) => $page
                ->where('release.state', 'released')
                ->where('release.published.version', 1)
                ->where('release.published.by', $this->officer->full_name)
                ->where('rows.0.state', 'published')
                ->where('counts.published', 1));
        $this->as($this->member->student->user)->get($this->sheetFor($this->member))->assertOk();
    }

    public function test_people_without_the_release_permission_are_refused_and_see_nothing(): void
    {
        $this->setupItems(['manual']);
        $this->markAndCompute($this->member);
        $this->approve($this->member->id);
        $student = $this->member->student->user;

        $this->as($student)->post(self::ENDPOINT, ['offering' => $this->offering->id])->assertForbidden();
        $this->as($student)->get('/admin/gradebook?offering='.$this->offering->id)->assertForbidden();
        $this->as($this->marker)->post(self::ENDPOINT, ['offering' => $this->offering->id])->assertForbidden();
        $this->assertSame(0, GradebookPublication::count());
        $this->as($student)->get($this->sheetFor($this->member))->assertNotFound();
        $this->assertSame(null, $this->gradeFor($this->member)->published_at);
    }

    public function test_an_incomplete_sheet_is_refused_on_the_desk_itself(): void
    {
        $this->setupItems(['manual']);
        $this->markAndCompute($this->member);

        $this->as($this->officer)->post(self::ENDPOINT, ['offering' => $this->offering->id])
            ->assertSessionHasErrors('publish');
        $this->assertSame(0, GradebookPublication::count());
    }

    public function test_republishing_a_released_sheet_surfaces_the_conflict(): void
    {
        $this->setupItems(['manual']);
        $this->markAndCompute($this->member);
        $this->approve($this->member->id);
        $this->as($this->officer)->post(self::ENDPOINT, ['offering' => $this->offering->id])->assertRedirect();

        $this->post(self::ENDPOINT, ['offering' => $this->offering->id])
            ->assertSessionHasErrors(['publish' => 'Every approved result is already released.']);
        $this->assertSame(1, GradebookPublication::count());
    }

    public function test_the_endpoint_validates_the_offering_reference(): void
    {
        $this->setupItems(['manual']);
        $this->as($this->officer)->post(self::ENDPOINT)->assertSessionHasErrors('offering');
        $this->post(self::ENDPOINT, ['offering' => 'not-a-uuid'])->assertSessionHasErrors('offering');
        $this->post(self::ENDPOINT, ['offering' => 'DEMO/NEVER/REGISTERED'])->assertSessionHasErrors('offering');
        $this->post(self::ENDPOINT, ['offering' => $this->offering->id])
            ->assertSessionHasErrors(['publish' => '1 of 1 results are not approved for release. Moderate them first.']);
        // D-04: the desk accepts the reference either way its lookup spelled it, and the sheet
        // preconditions still decide, so no publish happens without an approved result.
        $this->post(self::ENDPOINT, ['offering' => $this->offering->external_offering_id])
            ->assertSessionHasErrors(['publish' => '1 of 1 results are not approved for release. Moderate them first.']);
        $this->assertDatabaseCount('gradebook_publications', 0);
    }
}
