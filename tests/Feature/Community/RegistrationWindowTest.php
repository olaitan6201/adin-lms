<?php

namespace Tests\Feature\Community;

use App\Enums\RosterAuditAction;
use App\Enums\RosterStartProvenance;
use App\Models\AuditLog;
use App\Models\Enrolment;
use App\Services\Community\CommunityAudience;
use App\Services\Roster\RegistrationInterval;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;

/**
 * A timed release reaches only the learners registered when it opened, and the durable start is the
 * audit evidence rather than whichever timestamp the roster import last rewrote.
 */
final class RegistrationWindowTest extends CommunityTestCase
{
    private CarbonImmutable $cutoff;

    public function test_the_release_cutoff_follows_the_durable_registration_start(): void
    {
        $this->cutoff = CarbonImmutable::now()->subDays(5);
        $this->enrolled('ada', CarbonImmutable::now()->subDays(10));
        $this->enrolled('tunde', CarbonImmutable::now()->subDays(2));
        $this->assertSame(['ada'], $this->registered());
    }

    public function test_start_evidence_older_than_the_import_date_admits_the_learner(): void
    {
        $this->cutoff = CarbonImmutable::now()->subDays(5);
        $this->enrolled('ada', CarbonImmutable::now()->subDays(10));
        $this->enrolled('tunde', CarbonImmutable::now()->subDays(2));
        $this->start('tunde', CarbonImmutable::now()->subDays(9));
        $this->assertSame(['ada', 'tunde'], $this->registered());
    }

    public function test_a_reactivation_after_the_release_instant_removes_the_learner(): void
    {
        $this->cutoff = CarbonImmutable::now()->subDays(5);
        $this->enrolled('ada', CarbonImmutable::now()->subDays(10));
        $this->enrolled('tunde', CarbonImmutable::now()->subDays(8));
        $this->start('ada', CarbonImmutable::now()->subHour());
        $this->assertSame(['tunde'], $this->registered());
    }

    public function test_the_audit_evidence_is_scanned_once_and_joined_to_the_roster(): void
    {
        $registrations = Enrolment::query();
        RegistrationInterval::startedBy($registrations, CarbonImmutable::now());
        $sql = strtolower($registrations->toSql());

        $this->assertSame(1, substr_count($sql, 'audit_logs'));
        $this->assertStringContainsString('join', $sql);
        $this->assertStringContainsString('group by', $sql);
    }

    /** @return list<string> */
    private function registered(): array
    {
        return app(CommunityAudience::class)
            ->learners($this->course()->id, registeredBy: $this->cutoff)
            ->get()
            ->map(fn ($account): string => str($account->email)->before('@')->toString())
            ->sort()
            ->values()
            ->all();
    }

    private function enrolled(string $login, CarbonImmutable $at): void
    {
        $this->registration($login)->forceFill(['enrolled_at' => $at])->save();
    }

    private function start(string $login, CarbonImmutable $at): void
    {
        AuditLog::forceCreate([
            'subject_key' => 'enrolments:'.$this->registration($login)->id,
            'action' => RosterAuditAction::RegistrationStarted->value,
            'occurred_at' => $at,
            'details' => ['source_revision' => 2, 'start_provenance' => RosterStartProvenance::Reactivation->value],
        ]);
    }

    private function registration(string $login): Enrolment
    {
        return Enrolment::where('offering_id', $this->course()->id)
            ->whereHas('student', fn (Builder $students) => $students
                ->whereHas('user', fn (Builder $accounts) => $accounts->where('email', $login.'@demo.example.test')))
            ->sole();
    }
}
