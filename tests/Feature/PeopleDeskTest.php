<?php

namespace Tests\Feature;

use App\Enums\AccountStatus;
use App\Enums\RoleCode;
use App\Models\AuditLog;
use App\Models\Department;
use App\Models\Faculty;
use App\Models\Lecturer;
use App\Models\User;
use App\Services\Authority\ChangeRoleGrant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;
use Tests\Support\AcademicAccess;
use Tests\TestCase;

final class PeopleDeskTest extends TestCase
{
    use AcademicAccess, RefreshDatabase;

    public function test_directory_is_admin_only_and_reports_permission_flags(): void
    {
        $this->get('/admin/people')->assertRedirect(route('login'));

        $this->academicUser('ict_admin');
        $this->get('/admin/people')->assertForbidden();

        $this->academicUser();
        $response = $this->get('/admin/people')->assertOk();
        $response->assertInertia(fn (AssertableInertia $page) => $page
            ->component('Admin/People/Index')
            ->where('permissions.provision', true)
            ->where('permissions.inspect_roles', false)
            ->where('permissions.change_status', true)
            ->where('permissions.students', true)
            ->where('students_href', '/students')
            ->where('directory_href', '/admin/people')
            ->has('role_matrix', 11)
            ->has('permission_codes', 17)
            ->missing('accounts.0.password_hash')
            ->missing('accounts.0.auth_version')
            ->missing('accounts.0.remember_token'));
        $this->assertStringContainsString('no-store', (string) $response->headers->get('cache-control'));

        $this->academicUser('super_admin');
        $this->get('/admin/people')
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('permissions.inspect_roles', true)
                ->has('accounts.0.roles'));
    }

    public function test_super_admin_sees_scoped_roles_and_privileged_accounts(): void
    {
        $this->academicUser('super_admin');
        $faculty = Faculty::factory()->create();
        $department = Department::factory()->create();
        $target = User::factory()->create(['full_name' => 'Role Holder', 'email' => 'roles@example.test']);
        $privileged = User::factory()->create(['email' => 'administrator@example.test']);
        $changes = app(ChangeRoleGrant::class);
        $changes->apply($target->id, RoleCode::Dean, 'faculty:'.$faculty->id, false);
        $changes->apply($target->id, RoleCode::HeadOfDepartment, 'department:'.$department->id, false);
        $changes->apply($privileged->id, RoleCode::InstitutionalAdmin, 'institution', false);

        $this->get('/admin/people?q=roles@example.test')
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->has('accounts', 1)
                ->where('accounts.0.privileged', false)
                ->where('accounts.0.roles', fn ($roles): bool => collect($roles)
                    ->pluck('code')
                    ->sort()
                    ->values()
                    ->all() === ['dean', 'head_of_department'])
                ->where('accounts.0.identifier', 'roles@example.test'));

        $this->get('/admin/people?q=administrator@example.test')
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('accounts.0.privileged', true));
    }

    public function test_role_matrix_matches_the_catalogue_order(): void
    {
        $this->academicUser();

        $this->get('/admin/people')
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('role_matrix.0.code', 'super_admin')
                ->where('role_matrix.0.scope', 'institution')
                ->where('role_matrix.0.permissions', fn ($permissions): bool => in_array('grants.manage', $permissions->all(), true))
                ->where('role_matrix.10.code', 'registrar'));
    }

    public function test_pagination_links_are_relative_and_preserve_the_search(): void
    {
        $this->academicUser();
        foreach (range(1, 41) as $number) {
            User::factory()->create(['email' => "person{$number}@example.test"]);
        }

        $this->get('/admin/people?q=example.test')
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('pagination.previous', null)
                ->where('pagination.next', '/admin/people?q=example.test&page=2'));
        $this->get('/admin/people?q=example.test&page=2')
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('pagination.previous', '/admin/people?q=example.test&page=1')
                ->where('pagination.next', null));
    }

    public function test_zero_search_is_preserved_in_pagination_links(): void
    {
        $this->academicUser();
        foreach (range(1, 41) as $number) {
            User::factory()->create(['email' => "candidate0{$number}@example.test"]);
        }

        $this->get('/admin/people?q=0')
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('q', '0')
                ->where('pagination.next', '/admin/people?q=0&page=2'));
    }

    public function test_status_flash_is_rendered_once_and_targets_the_row(): void
    {
        $this->academicUser();
        $target = User::factory()->create(['full_name' => 'Flash Subject']);
        $this->patch("/accounts/$target->id", ['status' => 'suspended'])
            ->assertSessionHasNoErrors();

        $this->get('/admin/people')
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('flash', 'Suspended Flash Subject. Their active sessions were signed out.')
                ->where('flash_focus', $target->id));
        $this->get('/admin/people')
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('flash', null)
                ->where('flash_focus', null));
    }

    public function test_facets_narrow_the_directory_and_survive_pagination(): void
    {
        $this->academicUser('super_admin');
        $registrar = User::factory()->create(['email' => 'facet-registrar@example.test']);
        $suspended = User::factory()->create(['email' => 'facet-suspended@example.test', 'status' => AccountStatus::Suspended]);
        app(ChangeRoleGrant::class)->apply($registrar->id, RoleCode::Registrar, 'institution', false);
        foreach (range(1, 40) as $number) {
            User::factory()->create(['email' => "facet-person{$number}@example.test"]);
        }

        $this->get('/admin/people?q=facet')
            ->assertInertia(fn (AssertableInertia $page) => $page->has('accounts', 40));
        $this->get('/admin/people?q=facet&status=suspended')
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->has('accounts', 1)
                ->where('accounts.0.email', 'facet-suspended@example.test')
                ->where('filters.status', 'suspended')
                ->where('filters.role', null));
        $this->get('/admin/people?q=facet&role=registrar')
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->has('accounts', 1)
                ->where('accounts.0.email', 'facet-registrar@example.test')
                ->where('filters.role', 'registrar'));
        $this->get('/admin/people?q=facet&page=2')
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->has('accounts', 2)
                ->where('pagination.previous', '/admin/people?q=facet&page=1')
                ->where('pagination.next', null));
    }

    public function test_export_streams_the_current_results_and_records_the_audit(): void
    {
        $actor = $this->academicUser('super_admin');
        $holder = User::factory()->create(['full_name' => '=Formula Name', 'email' => 'exported@example.test']);
        app(ChangeRoleGrant::class)->apply($holder->id, RoleCode::Registrar, 'institution', false);
        User::factory()->create(['email' => 'hidden-export@example.test']);

        $response = $this->get('/admin/people/export?q=exported@example.test')->assertOk();
        $content = $response->streamedContent();
        $this->assertStringContainsString('Person,Email,Identifier,Roles,Unit,MFA,"Last active",Status', $content);
        $this->assertStringContainsString("'=Formula Name", $content);
        $this->assertStringContainsString('exported@example.test,exported@example.test,registrar,Institution-wide', $content);
        $this->assertStringContainsString('"Never signed in",active', $content);
        $this->assertStringNotContainsString('hidden-export@example.test', $content);

        $record = AuditLog::query()->where('action', 'directory.exported')->sole();
        $this->assertSame($actor->id, $record->actor_id);
        $this->assertSame(AuditLog::subject($actor), $record->subject_key);
        $this->assertSame('exported@example.test', $record->details['q']);
        $this->assertSame(1, $record->details['rows']);

        $this->academicUser('ict_admin');
        $this->get('/admin/people/export')->assertForbidden();
    }

    public function test_details_drawer_payload_loads_for_one_account(): void
    {
        $this->academicUser('super_admin');
        $target = User::factory()->create(['email' => 'drawer@example.test']);
        app(ChangeRoleGrant::class)->apply($target->id, RoleCode::Registrar, 'institution', false);

        $this->get("/admin/people?account=$target->id")
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('access.account.id', $target->id)
                ->where('access.account.full_name', $target->full_name)
                ->where('access.editable', true)
                ->has('access.grants', 1)
                ->where('access.grants.0.role', 'registrar')
                ->where('access.grants.0.scope', 'Institution')
                ->where('access.grants_href', "/accounts/$target->id/access")
                ->has('access.reference_hrefs.faculty'));

        $this->get('/admin/people')
            ->assertInertia(fn (AssertableInertia $page) => $page->where('access', null));

        $this->academicUser();
        $this->get("/admin/people?account=$target->id")
            ->assertInertia(fn (AssertableInertia $page) => $page->where('access', null));
    }

    public function test_search_matches_staff_numbers_and_granted_units(): void
    {
        $this->academicUser('super_admin');
        $lecturerUser = User::factory()->create(['full_name' => 'Staff Searcher', 'email' => 'staffer@example.test']);
        Lecturer::factory()->create(['user_id' => $lecturerUser->id, 'staff_number' => 'AOU/STA/4242']);
        $faculty = Faculty::factory()->create(['name' => 'Faculty of Fusion']);
        $department = Department::factory()->create(['name' => 'Quantum Metrology', 'faculty_id' => $faculty->id]);
        $dean = User::factory()->create(['email' => 'dean-search@example.test']);
        $head = User::factory()->create(['email' => 'head-search@example.test']);
        $changes = app(ChangeRoleGrant::class);
        $changes->apply($dean->id, RoleCode::Dean, 'faculty:'.$faculty->id, false);
        $changes->apply($head->id, RoleCode::HeadOfDepartment, 'department:'.$department->id, false);

        $this->get('/admin/people?q=AOU/STA/4242')
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->has('accounts', 1)
                ->where('accounts.0.identifier', 'AOU/STA/4242'));
        $this->get('/admin/people?q=Fusion')
            ->assertInertia(fn (AssertableInertia $page) => $page->has('accounts', 1));
        $this->get('/admin/people?q=Metrology')
            ->assertInertia(fn (AssertableInertia $page) => $page->has('accounts', 1));
    }
}
