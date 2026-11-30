<?php

namespace Tests\Feature;

use App\Enums\RoleCode;
use App\Models\Credential;
use App\Models\Department;
use App\Models\Faculty;
use App\Models\GuardianAccess;
use App\Models\RoleGrant;
use App\Models\Student;
use App\Models\User;
use Database\Seeders\DemoAccountSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use LogicException;
use Tests\TestCase;

final class DemoAccountSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_every_unseeded_role_gets_an_account_grant_and_authenticator(): void
    {
        $this->seed();

        $accounts = [
            'root@demo.example.test' => RoleCode::SuperAdmin,
            'ict@demo.example.test' => RoleCode::IctAdmin,
            'dean@demo.example.test' => RoleCode::Dean,
            'hod@demo.example.test' => RoleCode::HeadOfDepartment,
            'exams@demo.example.test' => RoleCode::ExaminationOfficer,
            'qa@demo.example.test' => RoleCode::QualityAssuranceOfficer,
            'registrar@demo.example.test' => RoleCode::Registrar,
            'guardian@demo.example.test' => RoleCode::Guardian,
        ];

        foreach ($accounts as $email => $code) {
            $user = User::where('email', $email)->sole();
            $this->assertTrue(
                RoleGrant::where('user_id', $user->id)
                    ->whereHas('role', fn ($role) => $role->where('code', $code->value))
                    ->exists(),
                "{$email} carries the {$code->value} grant",
            );

            $factor = Credential::where('user_id', $user->id)->where('kind', 'totp')->exists();
            $this->assertSame($code !== RoleCode::Guardian, $factor, "{$email} factor state");
        }

        $this->assertDatabaseCount('users', 12);
    }

    public function test_scoped_roles_grant_against_the_seeded_structure(): void
    {
        $this->seed();

        $dean = RoleGrant::whereHas('user', fn ($user) => $user->where('email', 'dean@demo.example.test'))->sole();
        $this->assertSame(Faculty::where('code', 'DEMO-SCI')->sole()->id, $dean->accessScope->faculty_id);

        $hod = RoleGrant::whereHas('user', fn ($user) => $user->where('email', 'hod@demo.example.test'))->sole();
        $this->assertSame(Department::where('code', 'DEMO-CS')->sole()->id, $hod->accessScope->department_id);
    }

    public function test_the_guardian_demo_account_reads_ada_completed_lessons(): void
    {
        $this->seed();

        $guardian = User::where('email', 'guardian@demo.example.test')->sole();
        $access = GuardianAccess::where('guardian_id', $guardian->id)->sole();

        $this->assertSame(Student::where('external_student_id', 'DEMO-ADA')->sole()->id, $access->student_id);
        $this->assertSame(['completed_lessons'], $access->allowed_fields);
        $this->assertNull($access->revoked_at);
    }

    public function test_reseeding_keeps_accounts_grants_and_authenticators(): void
    {
        $this->seed();
        $users = User::orderBy('email')->pluck('id')->all();
        $grants = RoleGrant::orderBy('id')->pluck('id')->all();
        $factors = Credential::orderBy('id')->pluck('id')->all();

        $this->seed();

        $this->assertSame($users, User::orderBy('email')->pluck('id')->all());
        $this->assertSame($grants, RoleGrant::orderBy('id')->pluck('id')->all());
        $this->assertSame($factors, Credential::orderBy('id')->pluck('id')->all());
        $this->assertDatabaseCount('guardian_access', 1);
    }

    public function test_demo_accounts_are_refused_outside_local_and_test(): void
    {
        $this->app->instance('env', 'production');
        $seeder = new DemoAccountSeeder;
        $seeder->setContainer($this->app);
        $this->expectException(LogicException::class);

        $this->app->call([$seeder, 'run']);
    }
}
