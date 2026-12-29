<?php

namespace Database\Seeders;

use App\Enums\RoleCode;
use App\Enums\ScopeType;
use App\Models\Credential;
use App\Models\Department;
use App\Models\Faculty;
use App\Models\GuardianAccess;
use App\Models\Student;
use App\Models\User;
use App\Services\Authority\ChangeRoleGrant;
use App\Services\Security\BackupCodes;
use App\Services\Security\TotpEnrollment;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Seeder;
use LogicException;
use PragmaRX\Google2FA\Google2FA;

/**
 * One demo sign-in per role the campus seed does not already cover (super admin, ICT, dean, HoD,
 * examinations, quality assurance, registrar, guardian). Runs after DemoCampusSeeder and
 * AuthoritySeeder; every account uses the factory password and gets an enrolled authenticator
 * whose secret is printed when seeded from the console.
 */
class DemoAccountSeeder extends Seeder
{
    public function run(ChangeRoleGrant $grants, TotpEnrollment $enrollment, BackupCodes $backups, Google2FA $totp): void
    {
        if (! app()->environment('local', 'testing')) {
            throw new LogicException('Demo accounts are restricted to local and test environments.');
        }

        $faculty = Faculty::where('code', 'DEMO-SCI')->firstOrFail();
        $department = Department::where('code', 'DEMO-CS')->firstOrFail();

        /** @var array<string, array{string, RoleCode, string}> */
        $accounts = [
            'root' => ['Root Demo', RoleCode::SuperAdmin, ScopeType::Institution->key()],
            'ict' => ['Ict Demo', RoleCode::IctAdmin, ScopeType::Institution->key()],
            'dean' => ['Dean Demo', RoleCode::Dean, ScopeType::Faculty->key($faculty->id)],
            'hod' => ['Hod Demo', RoleCode::HeadOfDepartment, ScopeType::Department->key($department->id)],
            'exams' => ['Examinations Demo', RoleCode::ExaminationOfficer, ScopeType::Institution->key()],
            'qa' => ['Quality Demo', RoleCode::QualityAssuranceOfficer, ScopeType::Institution->key()],
            'registrar' => ['Registrar Demo', RoleCode::Registrar, ScopeType::Institution->key()],
            'guardian' => ['Guardian Demo', RoleCode::Guardian, ScopeType::Institution->key()],
        ];

        foreach ($accounts as $login => [$name, $role, $scope]) {
            $email = "{$login}@adin-u.test";
            $user = User::where('email', $email)->first()
                ?? User::factory()->create(['email' => $email, 'full_name' => $name]);
            $grants->apply($user->id, $role, $scope, false);

            if ($role !== RoleCode::Guardian) {
                $this->enroll($user, $enrollment, $backups, $totp);
            }
        }

        $this->linkGuardian();
    }

    private function enroll(User $user, TotpEnrollment $enrollment, BackupCodes $backups, Google2FA $totp): void
    {
        if (Credential::where('user_id', $user->id)->where('kind', 'totp')->exists()) {
            if (! $backups->hasActive($user)) {
                $this->withModelEvents(fn () => $backups->replaceActive($user));
            }

            return;
        }

        $secret = $this->withModelEvents(function () use ($user, $enrollment, $backups, $totp): string {
            $secret = $enrollment->issue($user);
            if (! $enrollment->verify($user, (string) $totp->getCurrentOtp($secret))) {
                throw new LogicException("The demo authenticator for {$user->email} could not be enrolled.");
            }
            $backups->replaceActive($user);

            return $secret;
        });

        if (isset($this->command)) {
            $this->command->line("  {$user->email} · authenticator secret {$secret}");
        }
    }

    /**
     * DatabaseSeeder suppresses model events for its whole run, but Credential computes its
     * lookup digest in a saving hook, so enrollment needs the dispatcher restored.
     */
    private function withModelEvents(callable $callback): mixed
    {
        $previous = Model::getEventDispatcher();
        Model::setEventDispatcher(app('events'));

        try {
            return $callback();
        } finally {
            if ($previous === null) {
                Model::unsetEventDispatcher();
            } else {
                Model::setEventDispatcher($previous);
            }
        }
    }

    /** The guardian demo account may read Ada's completed lessons, approved by the demo officer. */
    private function linkGuardian(): void
    {
        $guardian = User::where('email', 'guardian@adin-u.test')->firstOrFail();
        $student = Student::where('external_student_id', 'DEMO-ADA')->firstOrFail();
        $access = GuardianAccess::where('guardian_id', $guardian->id)->where('student_id', $student->id)->first();

        if ($access !== null) {
            return;
        }

        $officer = User::where('email', 'officer@demo.example.test')->firstOrFail();
        (new GuardianAccess)->forceFill([
            'guardian_id' => $guardian->id,
            'student_id' => $student->id,
            'approved_by' => $officer->id,
            'allowed_fields' => ['completed_lessons'],
            'revoked_at' => null,
        ])->save();
    }
}
