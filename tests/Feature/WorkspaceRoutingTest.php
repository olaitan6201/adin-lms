<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Route;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

class WorkspaceRoutingTest extends TestCase
{
    public function test_every_public_workspace_deep_link_resolves_to_its_native_page(): void
    {
        $routes = collect(Route::getRoutes()->getRoutesByName())
            ->filter(fn ($route, string $name) => str_starts_with($name, 'workspace.'));
        $this->assertCount(31, $routes);
        $this->assertCount(31, $routes->map(fn ($route) => $route->defaults['component'])->unique());
        foreach ($routes as $name => $route) {
            $key = str_replace('.', '/', substr($name, strlen('workspace.')));
            $this->get(route($name))->assertInertia(fn (AssertableInertia $page) => $page
                ->component($route->defaults['component'], true)
                ->where('screenKey', $key)
                ->where('signedIn', false)
                ->where('portalIdentity', null)
                ->has('academicLinks', 0));
        }
    }

    public function test_live_desks_own_their_screens_and_leave_no_demo_duplicate(): void
    {
        $retired = ['admin.classroom', 'admin.communication', 'admin.calendar', 'admin.attendance',
            'admin.assignments', 'admin.cbt', 'admin.gradebook', 'lecturer.classroom'];
        foreach ($retired as $screen) {
            $this->assertFalse(Route::has("workspace.{$screen}"), "{$screen} still registers a demo route.");
        }

        $this->get('/demo/admin/calendar')->assertNotFound();
        $this->get('/demo/admin/attendance')->assertNotFound();
        $this->get('/demo/admin/assignments')->assertNotFound();
        $this->get('/demo/admin/cbt')->assertNotFound();
        $this->get('/demo/admin/gradebook')->assertNotFound();
        $this->get('/admin/gradebook')->assertRedirectToRoute('login');
    }

    public function test_demo_auth_routes_are_removed_and_account_routes_remain_available(): void
    {
        $this->get('/auth/signin')->assertNotFound();
        $this->get('/auth/recover')->assertNotFound();
        $this->get(route('login'))->assertInertia(fn (AssertableInertia $page) => $page->component('Auth/Login', true));
        $this->get(route('password.request'))->assertInertia(fn (AssertableInertia $page) => $page->component('Auth/ForgotPassword', true));
    }

    public function test_sample_exam_does_not_persist_and_private_pages_require_login(): void
    {
        $this->post(route('workspace.student.exam'))->assertMethodNotAllowed();
        $this->get('/admin/qa')->assertRedirectToRoute('login');
        $this->get('/student/downloads')->assertRedirectToRoute('login');
    }
}
