<?php

namespace App\Services\Security;

use App\Enums\MfaChallengeStage;
use App\Enums\MfaMethod;
use App\Models\Credential;
use App\Models\User;
use App\Support\Contracts\MfaContract;
use App\Support\Data\Mfa\MfaChallengeData;
use App\Support\Data\Mfa\MfaVerificationData;
use App\Support\Facades\Mfa;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use LogicException;

/**
 * Orchestrates the MFA challenge lifecycle: method state, permanent locking, pending-factor cleanup,
 * backup-code recovery and session transitions. Factor work is delegated through the Mfa facade.
 */
final class MfaChallengeService
{
    public function __construct(
        private MfaMethodState $state,
        private TotpEnrollment $authenticator,
        private BackupCodes $backups,
    ) {}

    public function matches(Request $request, User $user, MfaMethod $method): bool
    {
        return $this->state->effective($user, $request) === $method;
    }

    public function challenge(Request $request, User $user): MfaChallengeData
    {
        $method = $this->state->effective($user, $request);
        if ($method === null) {
            return new MfaChallengeData(
                method: null,
                stage: MfaChallengeStage::Choose,
            );
        }

        return $this->driver($method)->prepare($user);
    }

    public function select(Request $request, User $user, MfaMethod $method): bool
    {
        $allowed = DB::transaction(function () use ($user, $method): bool {
            $locked = User::whereKey($user->id)->lockForUpdate()->firstOrFail();
            if ($locked->mfa_method !== null) {
                return false;
            }
            if ($method === MfaMethod::Email && $this->authenticator->isActive($locked)) {
                return false;
            }
            if ($method === MfaMethod::Email) {
                Credential::where('user_id', $user->id)
                    ->where('kind', 'totp')
                    ->whereNotNull('expires_at')
                    ->delete();

                return true;
            }
            Credential::where('user_id', $user->id)->where('kind', 'email_code')->delete();

            return true;
        });
        if (! $allowed) {
            return false;
        }
        $this->state->remember($request, $method);
        $this->driver($method)->prepare($user);

        return true;
    }

    public function verify(MfaMethod $method, User $user, #[\SensitiveParameter] string $code): ?MfaVerificationData
    {
        return $this->driver($method)->verify($user, $code);
    }

    public function send(MfaMethod $method, User $user): bool
    {
        $driver = $this->driver($method);
        if (! $driver->supportsCodeDelivery()) {
            throw new LogicException('The selected sign-in method does not deliver codes.');
        }

        return $driver->send($user);
    }

    public function resendAvailableIn(MfaMethod $method, User $user): int
    {
        return $this->driver($method)->resendAvailableIn($user);
    }

    public function recoverWithBackupCode(Request $request, User $user, #[\SensitiveParameter] string $code): bool
    {
        if (! $this->backups->recover($user, $code)) {
            return false;
        }
        foreach (MfaMethod::cases() as $method) {
            $this->driver($method)->forgetLimits($user);
        }
        $request->session()->regenerate(true);
        $request->session()->forget('security.mfa_user');
        $this->state->forget($request);

        return true;
    }

    public function recoveryNotice(User $user): string
    {
        return $user->mfa_method?->recoveryNotice()
            ?? 'Backup code accepted. Set up your sign-in method and new backup codes to finish signing in.';
    }

    private function driver(MfaMethod $method): MfaContract
    {
        return Mfa::driver($method->value);
    }
}
