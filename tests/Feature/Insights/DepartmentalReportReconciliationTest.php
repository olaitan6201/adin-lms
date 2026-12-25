<?php

namespace Tests\Feature\Insights;

use App\Enums\EnrolmentStatus;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * LMS-15-01's reconciliation: every departmental figure the reports desk publishes — for the institution and
 * for a dean reading one faculty — is recounted from the rows the fixture recorded, so a report that drops a
 * row, counts a withdrawn seat, or reads an unapproved offering is refused by the data rather than by a
 * hand-typed total.
 */
final class DepartmentalReportReconciliationTest extends InsightCase
{
    use DepartmentalCampus;
    use DepartmentalQueries;

    public function test_the_institution_report_equals_the_campus_it_reads(): void
    {
        $this->departmentalCampus();
        $this->loginAs('officer');
        $report = $this->data('/reports?family=activity');
        $figures = $this->figures(null);

        $this->assertSame('Institution', $report['audience']);
        $this->assertSame($this->sorted($figures), $this->sorted($report['table']['totals']));
        $this->assertSame($this->sorted($this->departmentSeats(null)), $this->sorted($this->rowsOf($report['table']['rows'])));
        $this->assertSame(2, $figures['Participating departments'], 'The campus does not spread over two departments.');
        $this->assertSame(2, $figures['Active academic sessions'], 'The campus does not run two live sessions.');
        $this->assertGreaterThanOrEqual(2, $figures['Registrations']);
        $this->assertGreaterThanOrEqual(2, $figures['Published results']);
    }

    public function test_a_dean_reconciles_the_same_figures_inside_the_faculty(): void
    {
        $campus = $this->departmentalCampus();
        $this->loginAs('officer');
        $institution = $this->data('/reports?family=activity')['table']['totals'];
        $dean = User::factory()->create();
        $this->artisan('authority:grant', ['user' => $dean->id, 'role' => 'dean', 'scope' => 'faculty:'.$campus['faculty']])
            ->assertSuccessful();
        $this->actingAs($dean)->withSession(['security.mfa_user' => $dean->id]);
        $report = $this->data('/reports?family=activity');

        $this->assertSame('Academic unit', $report['audience']);
        $this->assertFalse($report['canViewInstitutionUsage']);
        $this->assertSame($this->sorted($this->figures($campus['faculty'])), $this->sorted($report['table']['totals']));
        $this->assertSame(['DEMO-EE'], array_keys($this->rowsOf($report['table']['rows'])));
        $this->assertLessThan($institution['Courses'], $report['table']['totals']['Courses']);
        $this->assertContains('Institution', array_column($this->data('/reports')['withheldScopes'], 'label'));
        $this->get('/reports?scope=institution')->assertForbidden();
        $this->get('/reports?family=institution-usage')->assertForbidden();
    }

    public function test_one_row_moves_only_the_figures_that_depend_on_it(): void
    {
        $campus = $this->departmentalCampus();
        $this->loginAs('officer');
        $before = $this->activity();
        DB::table('users')->where('id', $campus['user-eelect'])->update(['status' => 'suspended']);
        $offroll = $this->activity();
        DB::table('users')->where('id', $campus['user-eelect'])->update(['status' => 'active']);

        $this->assertSame($before['Active lecturers'] - 1, $offroll['Active lecturers']);
        $this->assertSame($before['Courses'], $offroll['Courses']);
        $this->assertSame($before['Published courses'], $offroll['Published courses']);
        $this->assertSame($before['Published results'], $offroll['Published results']);
        $this->assertSame($this->sorted($this->figures(null)), $this->sorted($this->activity()));

        $seat = DB::table('enrolments')->where('student_id', $campus['femi'])->where('offering_id', $campus['archive'])->value('id');
        $learner = DB::table('students')->where('id', $campus['femi'])->value('user_id');
        $marks = DB::table('attendance as a')->join('classes as c', 'c.id', '=', 'a.class_id')
            ->where('c.offering_id', $campus['archive'])->where('a.user_id', $learner)->count();
        DB::table('enrolments')->where('id', $seat)->update(['status' => EnrolmentStatus::Withdrawn->value]);
        $withdrawn = $this->activity();

        $this->assertSame($before['Registrations'] - 1, $withdrawn['Registrations']);
        $this->assertSame($before['Completed registrations'] - 1, $withdrawn['Completed registrations']);
        $this->assertSame($before['Engaged registrations'] - 1, $withdrawn['Engaged registrations']);
        $this->assertSame($before['Lessons visited'] - 2, $withdrawn['Lessons visited']);
        $this->assertSame($before['Registered students'], $withdrawn['Registered students'], 'A learner still seated elsewhere left the roll.');
        $this->assertSame($before['Completed lessons'], $withdrawn['Completed lessons']);
        $this->assertGreaterThan(0, $marks, 'The withdrawn seat held no mark, so the register figure proves nothing.');
        $this->assertSame($before['Attendance records'] - $marks, $withdrawn['Attendance records'], 'A withdrawn seat left its register rows on the roll.');
        $this->assertSame($before['Published results'], $withdrawn['Published results']);
        $this->assertSame($before['Participating departments'], $withdrawn['Participating departments']);
        $this->assertSame($this->sorted($this->figures(null)), $this->sorted($withdrawn));
    }

    /**
     * @return array<string, int>
     */
    private function activity(): array
    {
        return $this->data('/reports?family=activity')['table']['totals'];
    }

    /**
     * @param  list<list<string|int|null>>  $rows
     * @return array<string, string> the departmental rollup rows, keyed by department
     */
    private function rowsOf(array $rows): array
    {
        $found = [];
        foreach ($rows as $row) {
            if ($row[1] === 'Department registrations') {
                $found[$row[2]] = (string) $row[3];
            }
        }

        return $found;
    }

    /**
     * @param  array<array-key, mixed>  $values
     * @return array<array-key, mixed>
     */
    private function sorted(array $values): array
    {
        ksort($values);

        return $values;
    }
}
