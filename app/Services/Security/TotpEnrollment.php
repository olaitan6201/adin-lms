<?php

namespace App\Services\Security;

use App\Enums\AuthenticationOutcome;
use App\Enums\MfaChallengeStage;
use App\Enums\MfaMethod;
use App\Models\Credential;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use LogicException;
use PragmaRX\Google2FA\Google2FA;

class TotpEnrollment
{
    public function __construct(
        private Google2FA $totp,
        private AuthenticatorQr $qr,
    ) {}

    /**
     * @return array{stage: MfaChallengeStage, setup: array{secret: string, key: string, uri: string, qr_data_uri: string, account: string, issuer: string}|null}
     */
    public function prepare(User $user, ?string $issuer = null): array
    {
        return DB::transaction(function () use ($user, $issuer): array {
            User::whereKey($user->id)->lockForUpdate()->firstOrFail();
            $factor = $this->factor($user)->lockForUpdate()->first();
            if ($factor && $factor->expires_at === null) {
                return ['stage' => MfaChallengeStage::Challenge, 'setup' => null];
            }

            if ($factor && $factor->expires_at->isFuture()) {
                $secret = $this->decrypted($factor)['secret'];
            } else {
                $secret = $this->storePending($user, $factor);
            }

            $resolvedIssuer = $issuer !== null && trim($issuer) !== '' ? $issuer : (string) config('app.name');
            $uri = $this->provisioningUri($resolvedIssuer, $user->email, $secret);

            return ['stage' => MfaChallengeStage::Setup, 'setup' => [
                'secret' => $secret,
                'key' => trim(chunk_split($secret, 4, ' ')),
                'uri' => $uri,
                'qr_data_uri' => $this->qr->dataUri($uri),
                'account' => $user->email,
                'issuer' => $resolvedIssuer,
            ]];
        });
    }

    public function issue(User $user): string
    {
        return DB::transaction(function () use ($user): string {
            User::whereKey($user->id)->lockForUpdate()->firstOrFail();
            $factor = $this->factor($user)->lockForUpdate()->first();
            if ($factor && ($factor->expires_at === null || $factor->expires_at->isFuture())) {
                throw new LogicException('An active authenticator or pending enrollment already exists.');
            }

            return $this->storePending($user, $factor);
        });
    }

    public function isActive(User $user): bool
    {
        return $this->factor($user)->whereNull('expires_at')->exists();
    }

    public function verify(User $user, #[\SensitiveParameter] string $code): bool
    {
        return $this->verifyOutcome($user, $code) !== null;
    }

    public function verifyOutcome(User $user, #[\SensitiveParameter] string $code): ?AuthenticationOutcome
    {
        return DB::transaction(function () use ($user, $code): ?AuthenticationOutcome {
            $locked = User::whereKey($user->id)->lockForUpdate()->firstOrFail();
            if ($locked->mfa_method === MfaMethod::Email) {
                return null;
            }
            $factor = $this->factor($user)->lockForUpdate()->first();
            $pending = $factor && $factor->expires_at !== null && $factor->expires_at->isFuture();
            $active = $factor && $factor->expires_at === null;
            if (($pending || $active) && preg_match('/\A[0-9]{6}\z/', $code)) {
                $value = $this->decrypted($factor);
                $step = $this->totp->verifyKeyNewer($value['secret'], $code, $value['step'], 1, intdiv(now()->timestamp, 30));
                if (is_int($step)) {
                    $outcome = $pending
                        ? AuthenticationOutcome::AuthenticatorEnrolled
                        : AuthenticationOutcome::ChallengeAccepted;
                    User::whereKey($user->id)->whereNull('mfa_method')
                        ->update(['mfa_method' => MfaMethod::Authenticator->value]);
                    $user->forceFill(['mfa_method' => MfaMethod::Authenticator])
                        ->syncOriginalAttribute('mfa_method');

                    AuthEvents::record($user, $outcome);
                    $factor->expires_at = null;
                    $factor->protected_value = Crypt::encrypt(['secret' => $value['secret'], 'step' => $step]);
                    $factor->save();

                    return $outcome;
                }
            }

            AuthEvents::record($user, AuthenticationOutcome::ChallengeFailed);

            return null;
        });
    }

    private function provisioningUri(string $issuer, string $account, string $secret): string
    {
        $encodedIssuer = rawurlencode($issuer);
        $encodedAccount = rawurlencode($account);

        return "otpauth://totp/{$encodedIssuer}:{$encodedAccount}?secret={$secret}&issuer={$encodedIssuer}";
    }

    private function storePending(User $user, ?Credential $factor): string
    {
        $secret = $this->totp->generateSecretKey();
        $factor ??= new Credential;
        $factor->forceFill([
            'user_id' => $user->id,
            'kind' => 'totp',
            'expires_at' => now()->addMinutes(15),
            'protected_value' => Crypt::encrypt(['secret' => $secret, 'step' => 0]),
        ])->save();
        AuthEvents::record($user, AuthenticationOutcome::AuthenticatorIssued);

        return $secret;
    }

    /** @return array{secret: string, step: int} */
    private function decrypted(Credential $factor): array
    {
        $value = Crypt::decrypt($factor->protected_value);
        if (! is_array($value) || ! is_string($value['secret'] ?? null) || ! is_int($value['step'] ?? null)) {
            throw new LogicException('The authenticator credential is malformed.');
        }

        return ['secret' => $value['secret'], 'step' => $value['step']];
    }

    private function factor(User $user): Builder
    {
        return Credential::where('user_id', $user->id)->where('kind', 'totp');
    }
}
