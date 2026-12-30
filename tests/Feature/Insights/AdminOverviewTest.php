<?php

namespace Tests\Feature\Insights;

use App\Enums\ReportFamily;
use App\Enums\RoleCode;
use App\Models\Curriculum;
use App\Models\Department;
use App\Models\Offering;
use App\Models\User;
use App\Services\Authority\ChangeRoleGrant;
use App\Services\Security\TotpEnrollment;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use PragmaRX\Google2FA\Google2FA;

final class AdminOverviewTest extends InsightCase
{
    use AssessmentFixture;

    public function test_sign_in_and_mfa_land_on_admin_overview_and_the_shared_dashboard_keeps_its_own_route(): void
    {
        $admin = User::where('email', 'officer@demo.example.test')->firstOrFail();
        $secret = app(TotpEnrollment::class)->issue($admin);
        $this->post(route('login.store'), ['email' => $admin->email, 'password' => 'password'])
            ->assertRedirectToRoute('admin.overview');
        $this->get(route('admin.overview'))->assertRedirectToRoute('security.challenge');
        $this->post(route('security.challenge.method'), ['method' => 'authenticator'])
            ->assertRedirectToRoute('security.challenge');
        $this->post(route('security.verify'), ['code' => (new Google2FA)->getCurrentOtp($secret)])
            ->assertRedirectToRoute('security.backup-codes');
        $this->get(route('security.backup-codes'))->assertOk();
        $this->post(route('security.backup-codes'), ['acknowledged' => 1])
            ->assertRedirectToRoute('admin.overview');
        $this->get(route('home'))->assertRedirectToRoute('admin.overview');
        $this->assertSame('/admin/overview', $this->data(route('admin.overview'))['workspaceHome']);

        $offering = Offering::firstOrFail();
        $filters = ['offering' => $offering->id, 'family' => ReportFamily::InstitutionUsage->value];

        $this->get(route('insights.dashboard'))->assertOk();
        $this->get(route('insights.dashboard', $filters))->assertRedirect(route('insights.reports', $filters));
    }

    public function test_overview_rejects_guests_and_department_scope_and_keeps_the_department_dashboard(): void
    {
        $head = User::factory()->create();
        app(ChangeRoleGrant::class)->apply($head->id, RoleCode::HeadOfDepartment, 'department:'.Department::firstOrFail()->id, false);
        $url = route('admin.overview');

        $this->get($url)->assertRedirect(route('login'));
        $this->actingAs($head)->withSession(['security.mfa_user' => $head->id])->get($url)->assertForbidden();
        $this->assertSame('Academic unit', $this->data('/dashboard')['audience']);

        $ict = User::factory()->create();
        app(ChangeRoleGrant::class)->apply($ict->id, RoleCode::IctAdmin, 'institution', false);
        $this->actingAs($ict)->withSession(['security.mfa_user' => $ict->id])->get($url)->assertForbidden();
    }

    public function test_guest_admin_bookmark_does_not_override_a_students_landing(): void
    {
        $student = User::where('email', 'ada@demo.example.test')->firstOrFail();

        $this->get(route('admin.overview'))->assertRedirectToRoute('login');
        $this->post(route('login.store'), ['email' => $student->email, 'password' => 'password'])
            ->assertRedirectToRoute('student.overview');
        $this->get(route('admin.overview'))->assertForbidden();
    }

    public function test_overview_uses_live_counts_and_prototype_series_without_exposing_private_content(): void
    {
        $this->travelTo(now()->parse('2026-11-26 12:00:00 UTC'));
        $this->assessmentFixture($this->loginAs('ada'));
        $admin = $this->loginAs('officer');
        $approval = Curriculum::factory()->create(['status' => 'reviewed']);

        $page = $this->get(route('admin.overview'))->assertOk()->viewData('page');
        $overview = $page['props']['overview'];

        $this->assertSame('Admin/Overview', $page['component']);
        $this->assertTrue($page['props']['signedIn']);
        $this->assertSame(
            ['Registered students' => '2', 'Active course offerings' => '2', 'Active lecturers' => '1', 'Material completed' => '0%'],
            array_column($overview['tiles'], 'value', 'label'),
        );
        $this->assertSame('2026/2027', $overview['enrolment']['session']);
        $this->assertSame(['May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov'], $overview['enrolment']['labels']);
        $this->assertSame(['2026-05', '2026-06', '2026-07', '2026-08', '2026-09', '2026-10', '2026-11'], $overview['enrolment']['periods']);
        $this->assertCount(7, $overview['enrolment']['values']);
        $this->assertSame(
            ['Dec', 'Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov'],
            $overview['delivery']['labels'],
        );
        $this->assertSame('2025-12', $overview['delivery']['periods'][0]);
        $this->assertSame('2026-11', $overview['delivery']['periods'][11]);
        $this->assertCount(12, $overview['delivery']['values']);
        $this->assertContains('Database probe', array_column($overview['service']['metrics'], 'label'));
        $this->assertTrue($overview['examinations']['available']);
        $this->assertSame(['Exam One' => 'Open'], array_column($overview['examinations']['exams'], 'status', 'title'));
        $this->assertTrue(Str::isUuid($overview['examinations']['exams'][0]['id']));
        $this->assertTrue(Str::isUuid($overview['participation']['metrics'][0]['id']));
        $this->assertSame(0, $overview['participation']['metrics'][0]['value']);
        $this->assertSame(['Draft offering'], array_column($overview['approvals'], 'status'));
        $this->assertSame('/admin/delivery?intake=1', $overview['links']['offerings']);
        $this->assertStringNotContainsString('UNRELEASED', json_encode($overview, JSON_THROW_ON_ERROR));
        $this->get($overview['approvals'][0]['href'])->assertOk();
        app(ChangeRoleGrant::class)->apply($admin->id, RoleCode::SuperAdmin, 'institution', false);
        $this->assertContains(
            route('admin.academic-core', ['section' => 'versions'], false),
            array_column($this->data(route('admin.overview'))['overview']['approvals'], 'href'),
        );
    }

    public function test_approval_queue_names_who_requested_each_decision_and_how_long_it_has_waited(): void
    {
        $this->travelTo(now()->parse('2026-11-26 12:00:00 UTC'));
        $this->assessmentFixture($this->loginAs('ada'));
        $admin = $this->loginAs('officer');
        app(ChangeRoleGrant::class)->apply($admin->id, RoleCode::SuperAdmin, 'institution', false);
        app(ChangeRoleGrant::class)->apply($admin->id, RoleCode::ExaminationOfficer, 'institution', false);
        Curriculum::factory()->create(['status' => 'reviewed']);
        DB::table('grades')->where('revision', 3)->update(['published_at' => null, 'moderation_status' => 'pending']);
        $grade = DB::table('grades')->where('revision', 3)->value('id');
        $draft = Offering::where('status', 'draft')->firstOrFail();
        $lecturer = User::where('email', 'lecturer@demo.example.test')->sole();
        $this->record('audit_logs', [
            'actor_id' => $lecturer->id,
            'action' => 'grade.calculated',
            'subject_key' => "grades:$grade",
            'occurred_at' => now()->subHours(6),
        ]);
        $this->record('audit_logs', [
            'actor_id' => $admin->id,
            'action' => 'delivery.offering.created',
            'subject_key' => "offerings:{$draft->id}",
            'occurred_at' => now()->subDays(2),
        ]);

        $rows = collect($this->data(route('admin.overview'))['overview']['approvals'])->keyBy('status');
        $this->assertSame(['Result moderation', 'Curriculum approval', 'Draft offering'], $rows->keys()->all());
        $this->assertSame('Demo Lecturer', $rows['Result moderation']['requestedBy']);
        $this->assertSame('6 hours', $rows['Result moderation']['waiting']);
        $this->assertSame('Not recorded', $rows['Curriculum approval']['requestedBy']);
        $this->assertSame('Not recorded', $rows['Curriculum approval']['waiting']);
        $this->assertSame('Demo Academic Officer', $rows['Draft offering']['requestedBy']);
        $this->assertSame('2 days', $rows['Draft offering']['waiting']);
    }

    public function test_institution_overview_preserves_term_selection_and_rejects_an_unknown_term(): void
    {
        $this->loginAs('officer');
        $draft = Offering::where('status', 'draft')->firstOrFail();

        $overview = $this->data(route('admin.overview', ['term' => $draft->semester_id]))['overview'];

        $this->assertSame('2026/2027', $overview['enrolment']['session']);
        $this->assertSame('0', $overview['tiles'][1]['value']);
        $this->assertNull($overview['tiles'][3]['value']);
        $this->get(route('admin.overview', ['term' => (string) Str::uuid7()]))->assertNotFound();
        $this->getJson(route('admin.overview', ['offering' => $draft->id]))->assertUnprocessable();
    }

    public function test_exam_grant_enables_window_metadata_and_latest_bank_counts_without_question_content(): void
    {
        $this->travelTo(now()->parse('2026-11-26 12:00:00 UTC'));
        $offering = $this->assessmentFixture($this->loginAs('ada'));
        $bank = $this->record('question_banks', [
            'course_id' => $offering->curriculumCourse->course_id,
            'topic' => 'Bank topic',
        ]);
        $question = $this->record('questions', ['bank_id' => $bank]);
        foreach ([1 => 'essay', 2 => 'true_false'] as $revision => $kind) {
            $this->record('question_versions', [
                'question_id' => $question,
                'revision' => $revision,
                'kind' => $kind,
                'prompt' => 'Private prompt',
                'marking_key' => '{"answer":"private-key"}',
            ]);
        }
        $admin = $this->loginAs('officer');
        app(ChangeRoleGrant::class)->apply($admin->id, RoleCode::ExaminationOfficer, 'institution', false);

        $examinations = $this->data(route('admin.overview', ['term' => $offering->semester_id]))['overview']['examinations'];

        $this->assertSame([['label' => 'Objective', 'value' => 1, 'color' => '#10B981']], $examinations['bank']);
        $this->assertSame([[
            'id' => DB::table('examinations')->value('id'),
            'title' => 'Exam One',
            'meta' => 'DEMO-CSC101-2026-1 · Closes 27 Nov 2026, 12:00 · 2 candidates',
            'status' => 'Open',
        ]], $examinations['exams']);
        $this->assertStringNotContainsString('private-key', json_encode($examinations, JSON_THROW_ON_ERROR));
    }
}
