<?php

use App\Providers\AppServiceProvider;
use App\Providers\CommunityEventServiceProvider;
use App\Providers\MfaServiceProvider;
use App\Providers\ThrottleServiceProvider;

return [
    AppServiceProvider::class,
    CommunityEventServiceProvider::class,
    MfaServiceProvider::class,
    ThrottleServiceProvider::class,
];
