<?php

namespace App\Services\Portal;

use App\Console\Commands\HandoverPortalPlacements;
use App\Console\Commands\HydratePortalAcademicRecords;
use Closure;
use DomainException;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Artisan;

/**
 * The nightly portal load, for the installations that asked for one.
 *
 * Two facts decide this file. A feed without credentials cannot be dialled, so an installation that never set one
 * up must hold no schedule at all rather than a task that fails every night; and the placement handover reads the
 * registrations the hydration pass lands, so it follows that run instead of racing it. The window is named by
 * `portal.sync.at` — a 24-hour clock time — because a schedule inferred from "credentials exist" would start
 * dialling a live institutional feed the moment a DBA finished a grant, which is an operator's decision to make.
 *
 * Nothing here authorises a write. `--actor` and `--registrar` name who a run is filed under and who a review is
 * queued for; {@see HydratePortalAcademicRecords} and
 * {@see HandoverPortalPlacements} each refuse a value that does not hold an account, so a
 * nightly entry can be read back and traced to a person.
 */
final class PortalSyncSchedule
{
    /** A clock time as `dailyAt()` reads it: 0–23 hours, 0–59 minutes, no seconds and no words. */
    private const CLOCK = '/^([01]?\d|2[0-3]):[0-5]\d$/';

    /**
     * @param  Schedule  $schedule  The builder the framework hands the application's schedule closure.
     */
    public static function register(Schedule $schedule): void
    {
        $window = self::window();

        if ($window === null) {
            return;
        }

        $schedule->command('portal:hydrate', self::hydrationArguments())
            ->dailyAt($window)
            ->withoutOverlapping()
            ->then(self::handover());
    }

    /**
     * The hour the load runs, or null when this installation asked for no unattended load.
     *
     * A half-written window is refused rather than rounded away: `dailyAt('2:30 in the morning')` builds a cron
     * line that never matches, and a nightly feed that quietly stopped is the failure an operator notices last.
     */
    private static function window(): ?string
    {
        $named = config('portal.sync.at');

        if ($named === null || $named === '') {
            return null;
        }

        if (! is_string($named) || preg_match(self::CLOCK, $named) !== 1) {
            throw new DomainException('portal.sync.at names the nightly window as a 24-hour clock time, e.g. "02:30".');
        }

        return $named;
    }

    /**
     * The account a scheduled run files its trail under, which is the only way an unattended load has an author.
     *
     * The identifier is checked by the command rather than here: this closure runs for every console boot, and a
     * lookup would hold `artisan migrate` over a table the deployment has not written yet.
     */
    private static function hydrationArguments(): array
    {
        $actor = config('portal.sync.actor');

        return $actor === null || $actor === '' ? [] : ['--actor' => (string) $actor];
    }

    /**
     * The handover that follows a load which finished.
     *
     * `portal:placements` refuses to run without a registrar, since a queued review nobody owns is worse than a
     * later one, so an installation that named no registrar gets the hydration alone rather than a nightly failure.
     * Public because the step is worth pressing with an exit code of its own instead of waiting for a night that
     * matches: the schedule hands this very closure to the load's after-callback.
     *
     * @return Closure(int): void
     */
    public static function handover(): Closure
    {
        return function (int $exitCode): void {
            $registrar = config('portal.sync.registrar');

            if ($exitCode !== 0 || $registrar === null || $registrar === '') {
                return;
            }

            Artisan::call('portal:placements', ['--registrar' => (string) $registrar]);
        };
    }
}
