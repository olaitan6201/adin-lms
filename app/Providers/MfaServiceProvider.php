<?php

namespace App\Providers;

use App\Support\Contracts\MfaContract;
use App\Support\Managers\MfaManager;
use Illuminate\Support\ServiceProvider;

final class MfaServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton('mfa', fn ($app) => new MfaManager($app));

        $this->app->bind(
            MfaContract::class,
            fn ($app) => $app->make('mfa')
        );
    }
}
