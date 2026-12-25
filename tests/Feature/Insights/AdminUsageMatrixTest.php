<?php

namespace Tests\Feature\Insights;

use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * LMS-16-02's institution-wide reads: the standing census on /dashboard, the seven-day usage report beneath it and
 * the refusal that keeps both out of a faculty-scoped account. The figures are recounted from the departmental
 * campus — two faculties, two departments, three academic sessions of which one has closed — so the census has to
 * leave a finished session out of "active" while still counting every profile of the units it no longer teaches.
 */
final class AdminUsageMatrixTest extends InsightCase
{
    use AdminUsageQueries;
    use DepartmentalCampus;

    private const USAGE = '/reports?family=institution-usage';

    public function test_the_census_is_the_campus_population(): void
    {
        $this->departmentalCampus();
        $this->loginAs('officer');
        $census = $this->usage();
        $population = $this->populationRows();

        $this->assertSame($population, $this->data('/dashboard')['population'], 'The landing census disagrees with the rows it counts.');
        $this->assertSame($this->usageRows(), $census);
        $this->assertSame($population, array_slice($census, 0, count($population), true));
        $this->assertGreaterThan($population['Active academic sessions'], DB::table('academic_sessions')->count(),
            'Every session of the campus was counted as running today.');
        $this->assertSame(3, DB::table('academic_sessions')->count());
        $this->assertStringStartsWith('As of ', $this->table()[0][2]);
        $this->assertStringContainsString('inclusive start and end dates cover today', $this->table()[4][3]);
    }

    public function test_the_week_only_counts_what_fell_between_its_two_ends(): void
    {
        $this->departmentalCampus();
        $this->loginAs('officer');
        $before = $this->usage();
        [$officer, $lecturer] = [$this->campus('officer'), $this->campus('user-eelect')];
        $inside = $this->usageEnd()->copy()->subMinute();

        $this->signInAt($officer, $inside);
        $this->signInAt($officer, $this->usageStart()->copy()->addMinute(), 'oidc.accepted');
        $this->signInAt($lecturer, $this->usageStart()->copy()->subMinute());
        $this->signInAt($lecturer, $this->usageEnd()->copy()->addMinute(), 'oidc.accepted');
        $this->signInAt($lecturer, $inside, 'mfa.accepted');
        $this->signInAt($lecturer, $inside, 'password.failed');
        $this->record('login_events', ['user_id' => null, 'outcome' => 'password.accepted', 'occurred_at' => $inside]);
        $this->fileRevision($this->usageStart()->copy()->subMinute());
        $this->fileRevision($inside);

        $after = $this->usage();

        $this->assertSame($this->usageRows(), $after, 'The week\'s activity disagrees with the rows it counts.');
        $this->assertSame($before['Credential acceptances'] + 2, $after['Credential acceptances'],
            'A sign-in outside the week, a failed check, an MFA step or an anonymous event was counted as a credential acceptance.');
        $this->assertSame($before['Accounts with accepted credentials'] + 1, $after['Accounts with accepted credentials'],
            'Repeated acceptances were counted as separate accounts.');
        $this->assertSame($before['Assignment revisions received'] + 1, $after['Assignment revisions received'],
            'A revision received before the week began was counted.');
        $this->assertStringContainsString('does not establish MFA completion', $this->row('Accounts with accepted credentials')[3]);
    }

    public function test_a_faculty_scoped_account_cannot_read_the_institution_census(): void
    {
        $campus = $this->departmentalCampus();
        $dean = User::factory()->create();
        $this->artisan('authority:grant', ['user' => $dean->id, 'role' => 'dean', 'scope' => 'faculty:'.$campus['faculty']])
            ->assertSuccessful();
        $this->actingAs($dean)->withSession(['security.mfa_user' => $dean->id]);

        $this->assertSame('Academic unit', $this->data('/reports')['audience']);
        $this->assertNull($this->data('/dashboard')['population'], 'The census was published to an account without roster-wide access.');
        $this->assertFalse($this->data('/reports')['canViewInstitutionUsage']);
        $this->assertContains('Institution', array_column($this->data('/reports')['withheldScopes'], 'label'));
        $this->get('/reports?family=activity')->assertOk();

        foreach ([self::USAGE, '/reports?scope=institution', '/reports/export/xlsx?family=institution-usage', '/reports/export/pdf?family=institution-usage', '/admin/overview'] as $path) {
            $this->get($path)->assertForbidden();
        }
    }

    /** @return array<string, int> the published census, keyed by the measure it names */
    private function usage(): array
    {
        return array_column($this->table(), 1, 0);
    }

    /** @return list<array{0: string, 1: int, 2: string, 3: string}> the census rows in the order the report prints them */
    private function table(): array
    {
        return $this->data(self::USAGE)['table']['rows'];
    }

    /** @return array{0: string, 1: int, 2: string, 3: string} the row that names this measure */
    private function row(string $label): array
    {
        return collect($this->table())->firstWhere(0, $label);
    }

    /** Files one more revision of a submission the campus already holds, at the moment the caller places it. */
    private function fileRevision(Carbon $at): void
    {
        $submission = (string) DB::table('submissions')->value('id');
        $revision = (int) DB::table('submission_versions')->where('submission_id', $submission)->max('revision') + 1;
        $this->record('submission_versions', [
            'submission_id' => $submission, 'revision' => $revision,
            'receipt' => 'DEMO-WITNESS-'.$at->getTimestamp(), 'submitted_at' => $at,
            'submitted_by' => $this->campus('officer'), 'body' => 'Filed against the window.',
        ]);
    }
}
