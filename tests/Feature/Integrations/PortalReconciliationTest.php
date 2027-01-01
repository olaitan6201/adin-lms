<?php

namespace Tests\Feature\Integrations;

use App\Models\AuthSession;
use App\Models\Lecturer;
use App\Models\Student;
use App\Services\Integrations\PortalStudent;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Factory;
use Illuminate\Support\Facades\Http;
use Tests\Support\PortalMappingRehearsal;
use Tests\TestCase;

final class PortalReconciliationTest extends TestCase
{
    use RefreshDatabase;
    use SimulatesPortalLogin;

    public function test_independent_roster_detects_internally_valid_swaps_and_reports_only_counts(): void
    {
        $this->configurePortal();
        $approved = $this->roster(6);
        $before = Student::orderBy('id')->pluck('user_id', 'external_student_id')->all();
        $baseline = [$approved[0]];
        config(['student-sso.mappings' => $baseline]);

        // Both swapped rows still point to valid, distinct code/account pairs.
        $candidate = [
            $approved[0],
            ['issuer' => 'https://other.example.test'] + $approved[1],
            $approved[2],
            $approved[2],
            ['subject' => $approved[3]['subject']] + $approved[4],
            ['subject' => $approved[4]['subject']] + $approved[3],
            ['student_code' => 'SYN-NO-SUCH-CODE'] + $approved[5],
        ];
        $rehearsal = new PortalMappingRehearsal;
        $this->assertSame([
            'matched' => 1, 'missing' => 1, 'duplicate' => 1, 'conflict' => 3, 'unexpected' => 1,
        ], $rehearsal->reconcile($approved, $candidate));
        $this->assertSame($baseline, config('student-sso.mappings'));

        foreach ([$approved, array_reverse($approved)] as $corrected) {
            $this->assertSame([
                'matched' => 6, 'missing' => 0, 'duplicate' => 0, 'conflict' => 0, 'unexpected' => 0,
            ], $rehearsal->reconcile($approved, $corrected));
            $this->assertSame($baseline, config('student-sso.mappings'));
        }
        $this->assertSame($before, Student::orderBy('id')->pluck('user_id', 'external_student_id')->all());
        $this->assertDatabaseCount('users', 6);
        $this->assertDatabaseCount('auth_sessions', 0);
        Http::assertNothingSent();
    }

    public function test_reconciliation_neither_repairs_unlinked_accounts_nor_overrides_role_and_status_changes(): void
    {
        $this->configurePortal();
        $approved = $this->roster(4);
        $unlinked = Student::where('user_id', $approved[0]['user_id'])->sole();
        $unlinked->forceFill(['user_id' => null])->save();
        Lecturer::factory()->create(['user_id' => $approved[1]['user_id']]);
        Student::where('user_id', $approved[2]['user_id'])->update(['status' => 'suspended']);

        $this->assertSame([
            'matched' => 1, 'missing' => 0, 'duplicate' => 0, 'conflict' => 3, 'unexpected' => 0,
        ], (new PortalMappingRehearsal)->reconcile($approved, $approved));
        $this->assertNull($unlinked->fresh()->user_id);
        $this->assertDatabaseHas('lecturers', ['user_id' => $approved[1]['user_id']]);
        $this->assertDatabaseHas('students', ['user_id' => $approved[2]['user_id'], 'status' => 'suspended']);
        $this->assertDatabaseCount('users', 4);
        $this->assertSame([], config('student-sso.mappings'));
        Http::assertNothingSent();
    }

    public function test_mapping_rollback_preserves_revocation_and_requires_fresh_portal_authorization(): void
    {
        $student = Student::factory()->create();
        $this->configurePortal($student);
        $baseline = config('student-sso.mappings');
        config(['student-sso.cutover_user_ids' => [$student->user_id]]);
        $this->get($this->callbackUrl())->assertRedirectToRoute('student.overview');
        $original = AuthSession::sole();

        config(['student-sso.mappings' => []]);
        $this->get(route('profile.edit'))->assertRedirectToRoute('login');
        $this->assertNotNull($original->fresh()->revoked_at);
        config(['student-sso.mappings' => $baseline]);
        $this->assertTrue(app(PortalStudent::class)->resolve(self::ISSUER, self::SUBJECT)->is($student->user));
        $this->get(route('profile.edit'))->assertRedirectToRoute('login');
        $this->post('/login', ['email' => $student->user->email, 'password' => 'password'])->assertSessionHasErrors('email');
        $this->assertGuest();
        $this->assertSame(0, AuthSession::whereNull('revoked_at')->count());

        // The first fake captures the previous authorization's nonce and challenge.
        Http::swap((new Factory)->preventStrayRequests());
        $this->get($this->callbackUrl())->assertRedirectToRoute('student.overview');
        $this->assertAuthenticatedAs($student->user);
        $this->get(route('profile.edit'))->assertOk();

        $this->assertNotNull($original->fresh()->revoked_at);
        $this->assertDatabaseCount('auth_sessions', 2);
        $this->assertDatabaseHas('auth_sessions', ['user_id' => $student->user_id, 'revoked_at' => null]);
        $this->assertDatabaseCount('students', 1);
        $this->assertDatabaseCount('users', 1);
    }

    /** @return list<array{issuer: string, subject: string, student_code: string, user_id: string}> */
    private function roster(int $size): array
    {
        $approved = [];
        for ($index = 1; $index <= $size; $index++) {
            $code = 'SYN-STU-'.$index;
            $student = Student::factory()->create(['external_student_id' => $code]);
            $approved[] = [
                'issuer' => self::ISSUER,
                'subject' => 'synthetic-subject-'.$index,
                'student_code' => $code,
                'user_id' => $student->user_id,
            ];
        }

        return $approved;
    }
}
