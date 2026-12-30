<?php

namespace Tests\Feature\Admin;

use App\Models\LoginEvent;
use App\Models\User;
use Database\Seeders\DemoCampusSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\AcademicAccess;
use Tests\TestCase;

final class MfaSecurityDeskTest extends TestCase
{
    use AcademicAccess, RefreshDatabase;

    public function test_failed_email_codes_appear_on_the_security_desk_and_operations_failure_count(): void
    {
        $this->seed(DemoCampusSeeder::class);
        $this->academicUser('ict_admin');
        $subject = User::factory()->create(['full_name' => 'Email Challenger']);
        LoginEvent::forceCreate(['user_id' => $subject->id, 'outcome' => 'mfa.email_failed', 'occurred_at' => now()]);
        LoginEvent::forceCreate(['user_id' => $subject->id, 'outcome' => 'password.failed', 'occurred_at' => now()]);
        LoginEvent::forceCreate(['user_id' => $subject->id, 'outcome' => 'mfa.email_issued', 'occurred_at' => now()]);
        LoginEvent::forceCreate(['user_id' => $subject->id, 'outcome' => 'mfa.email_failed', 'occurred_at' => now()->subDays(2)]);

        $page = $this->get('/admin/administration')->assertOk()->viewData('page');
        $this->assertSame('Admin/Administration', $page['component']);
        $security = $page['props']['security'];
        $this->assertSame(2, $security['windowCount']);
        $this->assertCount(2, $security['events']);
        $row = collect($security['events'])->firstWhere('label', 'Failed email sign-in code');
        $this->assertNotNull($row);
        $this->assertSame('high', $row['level']);
        $this->assertSame('Email Challenger', $row['who']);

        $operations = $this->get('/operations')->assertOk()->viewData('page');
        $this->assertSame('Operations/Index', $operations['component']);
        $this->assertSame(2, $operations['props']['failedLogins']);
    }
}
