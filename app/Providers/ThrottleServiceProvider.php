<?php

namespace App\Providers;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

/**
 * The budgets that follow an operation rather than a screen.
 *
 * A route prefix gives each module its own allowance, which is right for a desk but wrong for a file: a workbook, a
 * CSV or a result sheet costs the platform a full read of a cohort and a document build, however the person reached
 * it. Six doors now sell the same sheet — reports, workload, gradebook, register, learner results, operations — and a
 * budget per door would let each be opened twenty times a minute, which is the point of a limit that has to be
 * shared. Keyed on the account, the ceiling is one per person; keyed on the address for a guest, because the guest
 * has no account to charge and the anonymous flood is the only thing left to stop.
 */
class ThrottleServiceProvider extends ServiceProvider
{
    /** A document build: expensive enough that one person should not want many a minute. */
    public const EXPORTS_PER_MINUTE = 20;

    /** A stored file leaving the private disk: ordinary desk behaviour, so metered loosely. */
    public const FILES_PER_MINUTE = 60;

    public function boot(): void
    {
        RateLimiter::for('exports', fn (Request $request): Limit => Limit::perMinute(self::EXPORTS_PER_MINUTE)
            ->by($this->owner($request)));

        RateLimiter::for('files', fn (Request $request): Limit => Limit::perMinute(self::FILES_PER_MINUTE)
            ->by($this->owner($request)));
    }

    private function owner(Request $request): string
    {
        return (string) ($request->user()?->id ?? $request->ip());
    }
}
