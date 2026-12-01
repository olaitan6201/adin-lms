<?php

namespace Tests\Feature;

use App\Enums\RoleCode;
use App\Models\AcademicSession;
use App\Models\AuditLog;
use App\Models\Course;
use App\Models\CurriculumCourse;
use App\Models\Offering;
use App\Models\Semester;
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

    public function test_an_offering_scoped_lecturer_exports_the_offering_unit(): void
    {
        $this->academicUser('super_admin');
        $lecturer = User::factory()->create(['email' => 'unit-lecturer@example.test']);
        $session = AcademicSession::factory()->create(['label' => '2026/2027']);
        $semester = Semester::factory()->create(['session_id' => $session->id, 'position' => 1]);
        $course = Course::factory()->create(['code' => 'MTH101']);
        $listing = CurriculumCourse::factory()->create(['course_id' => $course->id, 'title' => 'Applied Algebra']);
        $offering = Offering::factory()->create([
            'external_offering_id' => 'DEMO-MTH101',
            'curriculum_course_id' => $listing->id,
            'semester_id' => $semester->id,
            'section' => 'B',
        ]);
        app(ChangeRoleGrant::class)->apply($lecturer->id, RoleCode::Lecturer, "offering:$offering->id", false);

        $content = $this->get('/admin/people/export?q=unit-lecturer@example.test')
            ->assertOk()
            ->streamedContent();
        $this->assertStringContainsString(
            'unit-lecturer@example.test,unit-lecturer@example.test,lecturer,"MTH101 · Applied Algebra"',
            $content,
        );
    }
}
