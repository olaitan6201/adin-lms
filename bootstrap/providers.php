<?php

use App\Providers\AppServiceProvider;
use App\Providers\CommunityEventServiceProvider;
use App\Providers\ThrottleServiceProvider;

return [
    AppServiceProvider::class,
    CommunityEventServiceProvider::class,
    ThrottleServiceProvider::class,
];
