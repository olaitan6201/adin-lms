<?php

namespace Tests\Feature;

use App\Enums\PermissionCode;
use App\Enums\RoleCode;
use App\Models\ClassSession;
use App\Models\Offering;
use App\Models\Permission;
use App\Models\Role;
use App\Models\RolePermission;
use Carbon\CarbonImmutable;
use Inertia\Testing\AssertableInertia;
use Tests\Support\ClassroomTestCase;

final class AdminClassroomDeskTest extends ClassroomTestCase
{
    public function test_the_desk_reads_the_sessions_of_the_offering_in_the_path(): void
    {
        $this->academicUser();
        $this->post($this->deskUrl(), $this->draft())->assertSessionHasNoErrors();

        $this->get($this->deskUrl())->assertInertia(fn (AssertableInertia $page) => $page
            ->component('Admin/Classroom')
            ->has('sessions', 1)
            ->where('sessions.0.title', 'Week 3 seminar')
            ->where('sessions.0.state', 'scheduled')
            ->where('sessions.0.details.date', '2026-12-01')
            ->where('sessions.0.details.offering', 'DEMO-CSC101-2026-1')
            ->where('sessions.0.details.announcement', 'none')
            ->where('sessions.0.details.status', 'scheduled')
            ->where('store', $this->deskUrl())
            ->where('offeringLookup', '/admin/classroom/offerings')
            ->where('scope.id', 'DEMO-CSC101-2026-1')
            ->where('scope.label', 'DEMO-CSC101 · Introduction to Computing')
            ->missing('attendanceUrl')
            ->has('archive.recordings'));
    }

    public function test_a_bare_or_unknown_classroom_url_is_not_found(): void
    {
        $this->academicUser();

        $this->get('/admin/classroom')->assertNotFound();
        $this->get('/admin/classroom?offering=DEMO-CSC101-2026-1')->assertNotFound();
        $this->get('/admin/classroom/00000000-0000-7000-8000-000000000000')->assertNotFound();
    }

    public function test_each_offering_path_lists_only_its_own_sessions(): void
    {
        $this->academicUser();
        $other = Offering::whereExternalOfferingId('DEMO-CSC101-2026-2')->sole();
        $this->held($this->offering, 'First term seminar', '2026-12-01 09:00:00');
        $this->held($other, 'Second term seminar', '2027-02-01 09:00:00');

        $this->get($this->deskUrl())->assertInertia(fn (AssertableInertia $page) => $page
            ->has('sessions', 1)
            ->where('sessions.0.title', 'First term seminar'));

        $this->get($this->deskUrl($other))->assertInertia(fn (AssertableInertia $page) => $page
            ->has('sessions', 1)
            ->where('sessions.0.title', 'Second term seminar')
            ->where('store', $this->deskUrl($other)));
    }

    public function test_the_offering_lookup_requires_two_characters_and_is_not_cached(): void
    {
        $this->academicUser();

        $short = $this->getJson('/admin/classroom/offerings?q=C');
        $short->assertOk()->assertExactJson(['options' => []]);
        $this->assertStringContainsString('no-store', (string) $short->headers->get('Cache-Control'));

        $this->getJson('/admin/classroom/offerings?q=DEM')
            ->assertOk()
            ->assertJsonPath('options.0.value', 'DEMO-CSC101-2026-1');
    }

    public function test_attendance_links_are_withheld_without_assessment_authority(): void
    {
        $this->academicUser();
        $this->withoutExaminationCapability();
        $session = $this->classSession();

        $this->get($this->deskUrl())->assertInertia(fn (AssertableInertia $page) => $page
            ->where('sessions.0.attendanceUrl', null)
            ->where('sessions.0.attendanceDataUrl', null));

        $this->academicUser('super_admin');
        $this->get($this->deskUrl())->assertInertia(fn (AssertableInertia $page) => $page
            ->where('sessions.0.attendanceUrl', "/admin/attendance/{$session->id}/register")
            ->where('sessions.0.attendanceDataUrl', "/admin/attendance/{$session->id}/register-data"));
    }

    public function test_people_without_delivery_authority_cannot_read_the_desk(): void
    {
        $this->academicUser('examination_officer');

        $this->get($this->deskUrl())->assertForbidden();
    }

    private function held(Offering $offering, string $title, string $startsAt): ClassSession
    {
        return ClassSession::forceCreate([
            'offering_id' => $offering->id,
            'title' => $title,
            'status' => 'scheduled',
            'starts_at' => $startsAt,
            'ends_at' => CarbonImmutable::parse($startsAt)->addHour(),
        ]);
    }

    /**
     * Every role that can read this desk now also manages examinations, so the withheld case has to
     * take the capability out of the persisted matrix instead of choosing another role.
     */
    private function withoutExaminationCapability(): void
    {
        RolePermission::query()
            ->where('role_id', Role::where('code', RoleCode::InstitutionalAdmin->value)->value('id'))
            ->where('permission_id', Permission::where('code', PermissionCode::ExaminationsManage->value)->value('id'))
            ->delete();
    }
}
