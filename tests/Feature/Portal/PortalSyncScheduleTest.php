<?php

namespace Tests\Feature\Portal;

use App\Services\Portal\PortalSyncSchedule;
use DomainException;
use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * The opt-in nightly portal load: when it exists, what it runs, and what it declines to chain.
 *
 * Credentials alone must not start a schedule — a DBA finishing a grant is not an operator agreeing to dial a live
 * institutional feed every night — and a window written as prose must not quietly become a cron line that never
 * matches. Both halves are decided here, at the seam the framework reads, rather than inside a command.
 */
final class PortalSyncScheduleTest extends TestCase
{
    #[Test]
    public function an_installation_that_named_no_window_holds_no_portal_schedule(): void
    {
        config(['portal.sync.at' => null]);

        $this->assertSame([], $this->registered());
    }

    #[Test]
    public function a_named_window_loads_the_feed_at_that_hour_under_the_configured_account(): void
    {
        $actor = (string) Str::uuid();
        config(['portal.sync.at' => '02:30', 'portal.sync.actor' => $actor]);

        $events = $this->registered();

        $this->assertCount(1, $events);
        $hydration = $events[0];
        $this->assertSame('30 2 * * *', $hydration->getExpression());
        $this->assertStringContainsString('portal:hydrate', $hydration->command);
        $this->assertStringContainsString('--actor', $hydration->command);
        $this->assertStringContainsString($actor, $hydration->command);
    }

    #[Test]
    public function a_load_without_a_named_account_is_still_scheduled_rather_than_silently_dropped(): void
    {
        config(['portal.sync.at' => '02:30', 'portal.sync.actor' => null]);

        $events = $this->registered();

        $this->assertCount(1, $events);
        $this->assertStringNotContainsString('--actor', $events[0]->command);
    }

    #[Test]
    public function a_window_written_as_prose_is_refused_rather_than_turned_into_a_line_that_never_matches(): void
    {
        config(['portal.sync.at' => '2 in the morning']);

        $this->expectException(DomainException::class);
        $this->expectExceptionMessage('24-hour clock time');

        $this->registered();
    }

    #[Test]
    public function the_handover_follows_only_a_load_that_finished(): void
    {
        $registrar = (string) Str::uuid();
        config(['portal.sync.registrar' => $registrar]);
        Artisan::spy();

        (PortalSyncSchedule::handover())(0);
        (PortalSyncSchedule::handover())(1);

        Artisan::shouldHaveReceived('call')->withArgs(function (string $command, array $options) use ($registrar): bool {
            return $command === 'portal:placements' && $options === ['--registrar' => $registrar];
        })->once();
    }

    #[Test]
    public function a_window_with_no_registrar_hydrates_alone_rather_than_failing_every_night(): void
    {
        config(['portal.sync.registrar' => null]);
        Artisan::spy();

        (PortalSyncSchedule::handover())(0);

        Artisan::shouldNotHaveReceived('call');
    }

    /**
     * @return array<int, Event>
     */
    private function registered(): array
    {
        $schedule = new Schedule;
        PortalSyncSchedule::register($schedule);

        return $schedule->events();
    }
}
