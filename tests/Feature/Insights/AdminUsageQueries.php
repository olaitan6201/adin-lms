<?php

namespace Tests\Feature\Insights;

use App\Enums\AuthenticationOutcome;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * The institution-wide census: the standing populations the landing counts, and the events that fell inside the
 * seven-day window the usage report publishes. The window is read from the same clock the service uses, and the
 * planted witnesses below sit at least two seconds from either boundary so a ticking second cannot move a count.
 */
trait AdminUsageQueries
{
    /** @return array<string, int> the five standing populations, counted over every row of the campus */
    private function populationRows(): array
    {
        $today = now('UTC')->startOfSecond()->toDateString();

        return [
            'Student profiles' => DB::table('students')->count(),
            'Lecturer profiles' => DB::table('lecturers')->count(),
            'Catalogue courses' => DB::table('courses')->count(),
            'Departments' => DB::table('departments')->count(),
            'Active academic sessions' => DB::table('academic_sessions')
                ->where('starts_on', '<=', $today)->where('ends_on', '>=', $today)->count(),
        ];
    }

    /**
     * The census the reports desk publishes: the populations as they stand now, beside the activity of the last
     * seven days.
     *
     * @return array<string, int>
     */
    private function usageRows(): array
    {
        $accepted = DB::table('login_events')->whereNotNull('user_id')->whereIn('outcome', [
            AuthenticationOutcome::PasswordAccepted->value, AuthenticationOutcome::InstitutionAccepted->value,
        ])->where('occurred_at', '>', $this->usageStart())->where('occurred_at', '<=', $this->usageEnd());

        return $this->populationRows() + [
            'Accounts with accepted credentials' => (clone $accepted)->distinct()->count('user_id'),
            'Credential acceptances' => (clone $accepted)->count(),
            'Assignment revisions received' => $this->inWindow('submission_versions', 'submitted_at'),
            'Exam attempts started' => $this->inWindow('examination_attempts', 'started_at'),
        ];
    }

    /** @return Carbon the moment the seven-day window ends, which is the second the report is read at */
    private function usageEnd(): Carbon
    {
        return now('UTC')->startOfSecond();
    }

    /** @return Carbon the moment the seven-day window begins, excluded from the count */
    private function usageStart(): Carbon
    {
        return $this->usageEnd()->copy()->subDays(7);
    }

    private function inWindow(string $table, string $column): int
    {
        return DB::table($table)->where($column, '>', $this->usageStart())->where($column, '<=', $this->usageEnd())->count();
    }

    /** Records a sign-in outcome against the account, at a moment the caller places inside or outside the window. */
    private function signInAt(string $account, Carbon $at, string $outcome = 'password.accepted'): void
    {
        $this->record('login_events', ['user_id' => $account, 'outcome' => $outcome, 'occurred_at' => $at]);
    }
}
