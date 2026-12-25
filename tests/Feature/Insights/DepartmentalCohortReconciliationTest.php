<?php

namespace Tests\Feature\Insights;

use App\Models\User;

/**
 * LMS-15-01's cohort tables: completion, engagement, attendance and examinations are recounted row by row from
 * the departmental campus, for the institution and for a dean inside one faculty, so a table that drops an
 * offering, counts a withdrawn seat, credits an unvisited lesson or averages an unreleased score is refused by
 * the data rather than a typed total. See DepartmentalReportLimitTest for the fail-closed over-limit case.
 */
final class DepartmentalCohortReconciliationTest extends InsightCase
{
    use DepartmentalCampus;
    use DepartmentalCohortQueries;
    use DepartmentalQueries;

    public function test_the_cohort_tables_are_the_campus_rows(): void
    {
        $this->departmentalCampus();
        $this->loginAs('officer');

        $this->assertSame($this->completionRows(null, 'Institution total'), $this->table('completion')['rows']);
        $this->assertSame($this->engagementRows(null), $this->table('engagement')['rows']);
        $this->assertSame($this->attendanceRows(null), $this->table('attendance')['rows']);
        $this->assertSame($this->examinationRows(null), $this->table('examinations')['rows']);
        $this->assertContains('DEMO-CS', array_column($this->table('completion')['rows'], 0));
        $this->assertContains('DEMO-EE', array_column($this->table('completion')['rows'], 0));
        $this->assertGreaterThanOrEqual(4, count($this->engagementRows(null)), 'The campus offers too few courses.');
        $this->assertGreaterThan(3, count($this->attendanceRows(null)), 'The campus holds too few registers.');
        $this->assertSame(3, count($this->examinationRows(null)), 'The campus sits other than three papers.');
    }

    public function test_a_dean_sees_only_the_faculty_rows(): void
    {
        $campus = $this->departmentalCampus();
        $this->loginAs('officer');
        $whole = $this->table('completion')['rows'];
        $dean = User::factory()->create();
        $this->artisan('authority:grant', ['user' => $dean->id, 'role' => 'dean', 'scope' => 'faculty:'.$campus['faculty']])
            ->assertSuccessful();
        $this->actingAs($dean)->withSession(['security.mfa_user' => $dean->id]);

        $this->assertSame('Academic unit', $this->data('/reports')['audience']);
        $this->assertSame($this->completionRows($campus['faculty'], 'Selection total'), $this->table('completion')['rows']);
        $this->assertSame($this->engagementRows($campus['faculty']), $this->table('engagement')['rows']);
        $this->assertSame($this->attendanceRows($campus['faculty']), $this->table('attendance')['rows']);
        $this->assertSame($this->examinationRows($campus['faculty']), $this->table('examinations')['rows']);
        $this->assertLessThan(count($whole), count($this->table('completion')['rows']), 'The faculty rollup kept the institution.');
        $this->assertSame(['DEMO-EE', 'Selection total'], array_column($this->table('completion')['rows'], 0));
        $this->assertSame(2, count($this->engagementRows($campus['faculty'])), 'The faculty runs other than its two offerings.');
    }

    /**
     * @return array{rows: list<list<string|int>>, totals: array<string, int>}
     */
    private function table(string $family): array
    {
        return $this->data('/reports?family='.$family)['table'];
    }
}
