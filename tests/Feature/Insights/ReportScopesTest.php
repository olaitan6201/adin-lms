<?php

namespace Tests\Feature\Insights;

use App\Models\Offering;
use App\Models\User;
use Illuminate\Support\Facades\DB;

final class ReportScopesTest extends InsightCase
{
    use AssessmentFixture;

    public function test_the_institution_audience_opens_each_published_scope_by_its_own_url(): void
    {
        $this->loginAs('officer');
        $landing = $this->data('/reports');
        $this->assertSame('institution', $landing['scope']);
        $this->assertSame('activity', $landing['family']);
        $this->assertSame(['Institution', 'Faculty and department', 'Course'], array_column($landing['scopes'], 'label'));
        $this->assertSame(['activity', 'institution-usage'], $landing['scopes'][0]['families']);
        $this->assertStringContainsString('Learner-level rows are published', $landing['withheldScopes'][0]['reason']);
        $this->assertSame(['Student'], array_column($landing['withheldScopes'], 'label'));
        $this->assertSame(['faculty', 'completion'], [
            $this->data('/reports?family=completion')['scope'],
            $this->data('/reports?family=completion')['family'],
        ]);
        $faculty = $this->data('/reports?scope=faculty');
        $this->assertSame(['Scope', 'Offerings', 'Registrations', 'Completed', 'Completion rate'], $faculty['columns']);
        $this->assertSame('Institution total', end($faculty['table']['rows'])[0]);
        $course = $this->data('/reports?scope=course');
        $this->assertSame('attendance', $course['family']);
        $this->assertSame(['Offering', 'Class', 'Present', 'Absent', 'Excused', 'Unmarked'], $course['columns']);
        $this->assertSame('institution-usage', $this->data('/reports?scope=institution&family=institution-usage')['family']);
        $this->get('/reports?scope=student')->assertForbidden();
        $this->get('/reports/export/pdf?scope=student')->assertForbidden();
        $this->get('/reports?scope=institution&family=completion')->assertStatus(422);
        $this->assertTrue($landing['canViewInstitutionUsage']);
    }

    public function test_an_academic_unit_reader_lands_on_the_unit_scope_and_is_refused_the_rest(): void
    {
        $course = Offering::where('status', 'published')->firstOrFail();
        $dean = User::factory()->create();
        $faculty = $course->curriculumCourse->course->department->faculty_id;
        $this->artisan('authority:grant', ['user' => $dean->id, 'role' => 'dean', 'scope' => "faculty:$faculty"])->assertSuccessful();
        $this->actingAs($dean)->withSession(['security.mfa_user' => $dean->id]);
        $page = $this->data('/reports');
        $this->assertSame('Academic unit', $page['audience']);
        $this->assertSame('faculty', $page['scope']);
        $this->assertSame('activity', $page['family']);
        $this->assertSame(['Faculty and department', 'Course'], array_column($page['scopes'], 'label'));
        $this->assertSame(['activity', 'completion', 'engagement'], $page['scopes'][0]['families']);
        $this->assertSame(['Institution', 'Student'], array_column($page['withheldScopes'], 'label'));
        $this->get('/reports?scope=institution')->assertForbidden();
        $this->get('/reports?scope=student')->assertForbidden();
        $this->get('/reports?family=institution-usage')->assertForbidden();
        $this->get('/reports/export/xlsx?family=institution-usage')->assertForbidden();
    }

    public function test_a_learner_and_a_course_owner_are_only_published_the_scopes_they_can_read(): void
    {
        $this->loginAs('ada');
        $page = $this->data('/reports');
        $this->assertSame(['Course', 'Student'], array_column($page['scopes'], 'label'));
        $this->assertSame('student', $page['scope']);
        $this->assertSame('activity', $page['family']);
        $this->assertSame(['completion', 'engagement', 'attendance', 'examinations'], $page['scopes'][0]['families']);
        $this->get('/reports?scope=institution')->assertForbidden();
        $this->get('/reports?scope=faculty')->assertForbidden();
        $this->get('/reports?family=institution-usage')->assertForbidden();
        $this->assertSame('completion', $this->data('/reports?scope=course')['family']);
        $this->assertSame(['Selection total'], array_slice(array_column($this->data('/reports?family=completion')['table']['rows'], 0), -1));
        $this->loginAs('lecturer');
        $desk = $this->data('/reports');
        $this->assertSame(['Course', 'Student'], array_column($desk['scopes'], 'label'));
        $this->assertSame('student', $desk['scope']);
        $this->assertSame('activity', $desk['family']);
        $this->get('/reports?scope=faculty')->assertForbidden();
    }

    public function test_learner_and_course_owner_scopes_never_carry_unreleased_results_or_answer_keys(): void
    {
        $ada = $this->loginAs('ada');
        $course = $this->assessmentFixture($ada);
        $this->assertSame(97.0, (float) DB::table('assessment_scores')->whereNull('released_at')->value('points'));
        foreach (['student', 'course'] as $scope) {
            $payload = strtolower(json_encode($this->data("/reports?scope=$scope&offering=$course->id")));
            $this->assertStringNotContainsString('unreleased', $payload);
            $this->assertStringNotContainsString('answer', $payload);
            $this->assertStringNotContainsString('rubric', $payload);
        }

        $examinations = $this->data("/reports?scope=course&family=examinations&offering=$course->id");
        $this->assertSame('45.00', $examinations['table']['rows'][0][3]);
    }
}
