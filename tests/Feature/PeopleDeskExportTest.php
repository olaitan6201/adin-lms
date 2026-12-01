<?php

namespace Tests\Feature;

use App\Enums\RoleCode;
use App\Models\AuditLog;
use App\Models\User;
use App\Services\Authority\ChangeRoleGrant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\AcademicAccess;
use Tests\TestCase;

final class PeopleDeskExportTest extends TestCase
{
    use AcademicAccess, RefreshDatabase;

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
}
