<?php

namespace App\Support\Facades;

use App\Support\Managers\MfaManager;
use Illuminate\Support\Facades\Facade;

/**
 * @method static \App\Support\Data\Mfa\MfaChallengeData prepare(\App\Models\User $user)
 * @method static \App\Support\Data\Mfa\MfaVerificationData|null verify(\App\Models\User $user, string $code)
 * @method static bool supportsCodeDelivery()
 * @method static bool send(\App\Models\User $user)
 * @method static int resendAvailableIn(\App\Models\User $user)
 * @method static void forgetLimits(\App\Models\User $user)
 *
 * @see MfaManager
 */
final class Mfa extends Facade
{
    protected static function getFacadeAccessor(): string
    {
        return 'mfa';
    }
}
