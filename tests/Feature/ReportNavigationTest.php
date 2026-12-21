<?php

namespace Tests\Feature;

use App\Models\CourseRevision;
use App\Models\CurriculumAdoption;
use App\Models\Student;
use App\Services\Academics\AdminNavigation;
use App\Services\Academics\OfficialPlacementRegister;
use App\Services\Quality\QualityDeskPage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\AcademicAccess;
use Tests\Support\BuildsPlacementScenario;
use Tests\TestCase;

final class ReportNavigationTest extends TestCase
{
    use AcademicAccess, BuildsPlacementScenario, RefreshDatabase;

    public function test_sign_in_history_is_linked_only_for_authorized_admins(): void
    {
        $reader = $this->academicUser('ict_admin');
        $links = app(AdminNavigation::class)->flat($reader);
        $link = collect($links)->firstWhere('label', 'Sign-in history');
        $this->assertNotNull($link);
        $this->get($link['href'])->assertOk();
        $other = $this->academicUser('institutional_admin');
        $this->assertNotContains('Sign-in history', array_column(app(AdminNavigation::class)->flat($other), 'label'));
        $this->get(route('security.events'))->assertForbidden();
    }

    public function test_quality_rows_link_the_course_and_only_registrar_corrections(): void
    {
        $registrar = $this->academicUser('registrar');
        $pin = CurriculumAdoption::factory()->create()->activeDecision;
        $update = app(OfficialPlacementRegister::class)->queue($registrar, $this->placementRow(Student::factory()->create(), $pin));
        $revision = CourseRevision::factory()->reviewed()->create();
        $reviewer = $this->academicUser('quality_assurance_officer');
        $queue = app(QualityDeskPage::class)->read(null, $reviewer)['queue'];
        $outline = collect($queue)->firstWhere('area', 'Catalogue');
        $correction = collect($queue)->firstWhere('area', 'Records');
        $this->assertStringContainsString('course='.$revision->course_id, $outline['href']);
        $this->get($outline['href'])->assertOk();
        $this->assertNull($correction['href']);
        $this->get(route('admin.placements.index', $update))->assertForbidden();
        $queue = app(QualityDeskPage::class)->read(null, $registrar)['queue'];
        $correction = collect($queue)->firstWhere('area', 'Records');
        $this->assertSame(route('admin.placements.index', $update, false), $correction['href']);
        $this->actingAs($registrar)->withSession(['security.mfa_user' => $registrar->id])->get($correction['href'])->assertOk();
    }
}
