<?php

namespace Tests\Feature;

use App\Enums\RoleCode;
use App\Models\AcademicSession;
use App\Models\AccessScope;
use App\Models\AuthSession;
use App\Models\Course;
use App\Models\CurriculumCourse;
use App\Models\Faculty;
use App\Models\Offering;
use App\Models\Role;
use App\Models\RoleGrant;
use App\Models\Semester;
use App\Models\User;
use App\Services\Authority\ChangeRoleGrant;
use App\Services\Security\WebSessions;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Inertia\Testing\AssertableInertia;
use Tests\Support\AcademicAccess;
use Tests\TestCase;

final class PeopleDeskRecordTest extends TestCase
{
    use AcademicAccess, RefreshDatabase;

    public function test_super_admin_saves_role_and_idle_and_ignores_the_email(): void
    {
        $this->academicUser('super_admin');
        $target = User::factory()->create(['email' => 'record@example.test']);
        $faculty = Faculty::factory()->create();

        $this->put("/accounts/$target->id", [
            'role' => 'dean',
            'reference' => $faculty->code,
            'idle_minutes' => 30,
            'email' => 'moved@example.test',
        ])->assertRedirect()->assertSessionHas('status', "Saved changes for $target->full_name.");

        $target->refresh();
        $this->assertSame(30, $target->idle_timeout_minutes);
        $this->assertSame('record@example.test', $target->email);
        $this->assertDatabaseHas('role_grants', [
            'user_id' => $target->id,
            'role_id' => Role::query()->where('code', 'dean')->value('id'),
        ]);
        $this->assertSame(1, RoleGrant::query()->where('user_id', $target->id)->count());
        $this->assertDatabaseHas('audit_logs', ['subject_key' => "users:$target->id", 'action' => 'account.updated']);
        $this->assertDatabaseHas('audit_logs', ['subject_key' => "users:$target->id", 'action' => 'role.granted']);
    }

    public function test_a_saved_idle_timeout_bounds_new_sessions(): void
    {
        $this->academicUser('super_admin');
        $target = User::factory()->create(['idle_timeout_minutes' => 30]);
        $request = Request::create('/');
        $request->setLaravelSession($this->app->make('session.store'));

        app(WebSessions::class)->start($request, $target);

        $session = AuthSession::query()->where('user_id', $target->id)->sole();
        $this->assertSame(30, (int) round(now()->diffInMinutes($session->expires_at)));
    }

    public function test_the_same_role_save_keeps_the_existing_grant(): void
    {
        $this->academicUser('super_admin');
        $target = User::factory()->create();
        app(ChangeRoleGrant::class)->apply($target->id, RoleCode::Registrar, 'institution', false);
        $grant = RoleGrant::query()->where('user_id', $target->id)->sole();

        $this->put("/accounts/$target->id", ['role' => 'registrar'])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $this->assertSame(1, RoleGrant::query()->where('user_id', $target->id)->count());
        $this->assertDatabaseHas('role_grants', ['id' => $grant->id]);
        $this->assertDatabaseMissing('audit_logs', ['subject_key' => "users:$target->id", 'action' => 'role.revoked']);
    }

    public function test_record_saves_roll_back_when_the_role_change_is_refused(): void
    {
        $this->academicUser('institutional_admin');
        $target = User::factory()->create();

        $this->put("/accounts/$target->id", ['role' => 'dean', 'idle_minutes' => 30])
            ->assertSessionHasErrors(['role']);

        $this->assertNull($target->fresh()->idle_timeout_minutes);
        $this->assertSame(0, RoleGrant::query()->where('user_id', $target->id)->count());
    }

    public function test_a_scoped_role_requires_its_reference_and_rolls_back(): void
    {
        $this->academicUser('super_admin');
        $target = User::factory()->create();

        $this->put("/accounts/$target->id", ['role' => 'dean', 'idle_minutes' => 60])
            ->assertSessionHasErrors(['reference']);

        $this->assertNull($target->fresh()->idle_timeout_minutes);
        $this->assertSame(0, RoleGrant::query()->where('user_id', $target->id)->count());
    }

    public function test_an_administrator_cannot_assign_a_role_to_themselves(): void
    {
        $self = $this->academicUser('super_admin');

        $this->put("/accounts/$self->id", ['role' => 'registrar'])
            ->assertSessionHasErrors(['role']);

        $this->assertSame(1, RoleGrant::query()->where('user_id', $self->id)->count());
    }

    public function test_the_setup_role_cannot_be_assigned_through_the_desk(): void
    {
        $this->academicUser('super_admin');
        $target = User::factory()->create();

        $this->put("/accounts/$target->id", ['role' => 'super_admin', 'reference' => 'institution'])
            ->assertSessionHasErrors(['role']);
        $this->post("/accounts/$target->id/access", ['role' => 'super_admin', 'reference' => 'institution'])
            ->assertSessionHasErrors(['role']);

        $this->assertSame(0, RoleGrant::query()->where('user_id', $target->id)->count());
    }

    public function test_accounts_without_administration_cannot_save_records(): void
    {
        $this->academicUser('examination_officer');
        $target = User::factory()->create();

        $this->put("/accounts/$target->id", ['idle_minutes' => 30])->assertForbidden();
        $this->assertNull($target->fresh()->idle_timeout_minutes);
    }

    public function test_the_drawer_shows_the_saved_idle_timeout_and_record_endpoint(): void
    {
        $this->academicUser('super_admin');
        $target = User::factory()->create(['idle_timeout_minutes' => 30]);

        $this->get("/admin/people?account=$target->id")
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('access.account.idle_minutes', 30)
                ->where('access.record_href', "/accounts/$target->id")
                ->where('idle_minutes', (int) config('session.lifetime')));
    }

    public function test_the_drawer_save_ignores_email_changes(): void
    {
        $this->academicUser('super_admin');
        $target = User::factory()->create(['email' => 'before@example.test']);

        $this->put("/accounts/$target->id", ['email' => 'After@example.test'])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $this->assertSame('before@example.test', $target->fresh()->email);
        $this->assertDatabaseMissing('audit_logs', [
            'subject_key' => "users:$target->id",
            'action' => 'account.updated',
        ]);
    }

    public function test_resaving_an_unchanged_scoped_role_records_its_reference(): void
    {
        $this->academicUser('super_admin');
        $target = User::factory()->create();
        // The demo seeder records legacy grants directly, so mirror that shape here.
        $institution = AccessScope::unguarded(fn () => AccessScope::firstOrCreate(['scope_key' => 'institution']));
        $grant = RoleGrant::unguarded(fn () => RoleGrant::create([
            'user_id' => $target->id,
            'role_id' => Role::query()->where('code', RoleCode::Lecturer)->value('id'),
            'scope_id' => $institution->id,
        ]));
        $session = AcademicSession::factory()->create(['label' => '2026/2027']);
        $semester = Semester::factory()->create(['session_id' => $session->id, 'position' => 1]);
        $course = Course::factory()->create(['code' => 'CSC101']);
        $listing = CurriculumCourse::factory()->create(['course_id' => $course->id, 'title' => 'Introduction to Computing']);
        $offering = Offering::factory()->create([
            'external_offering_id' => 'DEMO-CSC101',
            'curriculum_course_id' => $listing->id,
            'semester_id' => $semester->id,
            'section' => 'A',
        ]);

        $this->put("/accounts/$target->id", ['role' => 'lecturer', 'reference' => 'DEMO-CSC101'])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $this->assertDatabaseMissing('role_grants', ['id' => $grant->id]);
        $resaved = RoleGrant::query()->where('user_id', $target->id)->sole();
        $this->assertSame(RoleCode::Lecturer, $resaved->role->code);
        $this->assertSame("offering:$offering->id", $resaved->accessScope->scope_key);
        $this->assertDatabaseHas('audit_logs', ['subject_key' => "users:$target->id", 'action' => 'role.revoked']);
        $this->assertDatabaseHas('audit_logs', ['subject_key' => "users:$target->id", 'action' => 'role.granted']);
        $this->get("/admin/people?q=$target->email")
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('accounts.0.unit', 'CSC101 · Introduction to Computing'));
    }
}
