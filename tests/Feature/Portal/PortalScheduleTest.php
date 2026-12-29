<?php

namespace Tests\Feature\Portal;

use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule as ScheduleFacade;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * The opt-in recurring portal load: when it exists, what it runs, and what it declines to chain.
 *
 * Credentials alone must not start a schedule — a DBA finishing a grant is not an operator agreeing to dial a live
 * institutional feed every six hours — so the schedule is enabled by its own flag.
 */
final class PortalScheduleTest extends TestCase
{
    #[Test]
    public function an_installation_that_did_not_opt_in_holds_no_portal_schedule(): void
    {
        config(['portal.sync.enabled' => false, 'portal.sync.actor' => (string) Str::uuid()]);

        $this->assertSame([], $this->portalEvents());
    }

    #[Test]
    public function an_enabled_load_runs_every_six_hours_under_the_configured_account(): void
    {
        $actor = (string) Str::uuid();
        config(['portal.sync.enabled' => true, 'portal.sync.actor' => $actor]);

        $events = $this->portalEvents();

        $this->assertCount(1, $events);
        $hydration = $events[0];
        $this->assertSame('0 */6 * * *', $hydration->getExpression());
        $this->assertTrue($hydration->withoutOverlapping);
        $this->assertStringContainsString('portal:hydrate', $hydration->command);
        $this->assertStringContainsString('--actor', $hydration->command);
        $this->assertStringContainsString($actor, $hydration->command);
    }

    #[Test]
    public function a_load_without_a_named_account_is_still_scheduled_rather_than_silently_dropped(): void
    {
        config(['portal.sync.enabled' => true, 'portal.sync.actor' => null]);

        $events = $this->portalEvents();

        $this->assertCount(1, $events);
        $this->assertStringNotContainsString('--actor', $events[0]->command);
    }

    #[Test]
    public function the_handover_follows_only_a_load_that_finished(): void
    {
        $registrar = (string) Str::uuid();
        config(['portal.sync.enabled' => true, 'portal.sync.actor' => null, 'portal.sync.registrar' => $registrar]);
        $event = $this->portalEvents()[0];
        Artisan::spy();

        $event->exitCode = 1;
        $event->callAfterCallbacks($this->app);
        Artisan::shouldNotHaveReceived('call');

        $event->exitCode = 0;
        $event->callAfterCallbacks($this->app);

        Artisan::shouldHaveReceived('call')->withArgs(function (string $command, array $options) use ($registrar): bool {
            return $command === 'portal:placements' && $options === ['--registrar' => $registrar];
        })->once();
    }

    #[Test]
    public function a_load_with_no_registrar_hydrates_alone_rather_than_failing_every_six_hours(): void
    {
        config(['portal.sync.enabled' => true, 'portal.sync.actor' => null, 'portal.sync.registrar' => null]);
        $event = $this->portalEvents()[0];
        Artisan::spy();

        $event->exitCode = 0;
        $event->callAfterCallbacks($this->app);

        Artisan::shouldNotHaveReceived('call');
    }

    /**
     * @return array<int, Event>
     */
    private function portalEvents(): array
    {
        $schedule = new Schedule;
        $original = app(Schedule::class);
        app()->instance(Schedule::class, $schedule);
        ScheduleFacade::clearResolvedInstance(Schedule::class);

        try {
            require base_path('routes/console.php');
        } finally {
            app()->instance(Schedule::class, $original);
            ScheduleFacade::clearResolvedInstance(Schedule::class);
        }

        return array_values(array_filter(
            $schedule->events(),
            fn (Event $event): bool => str_contains($event->command, 'portal:hydrate'),
        ));
    }
}
