<?php

namespace App\Services\Security;

use App\Enums\AuthenticationOutcome;
use App\Models\Credential;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

final class BackupCodes
{
    public const COUNT = 10;

    public const DISPLAY_MINUTES = 15;

    private const ALPHABET = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';

    private const LENGTH = 12;

    /** @return array{codes: list<string>, expires_at: Carbon} */
    public function issuePending(User $user): array
    {
        return DB::transaction(function () use ($user): array {
            $this->lock($user);
            $expires = now()->addMinutes(self::DISPLAY_MINUTES);
            $codes = $this->replace($user, $expires);
            AuthEvents::record($user, AuthenticationOutcome::BackupCodesIssued);

            return ['codes' => $codes, 'expires_at' => $expires];
        });
    }

    /** @return list<string> */
    public function replaceActive(User $user): array
    {
        return DB::transaction(function () use ($user): array {
            $this->lock($user);
            $codes = $this->replace($user, null);
            AuthEvents::record($user, AuthenticationOutcome::BackupCodesRegenerated);

            return $codes;
        });
    }

    public function activatePending(User $user): bool
    {
        return DB::transaction(function () use ($user): bool {
            $this->lock($user);
            $active = Credential::where('user_id', $user->id)->where('kind', 'backup_code')->whereNull('expires_at');
            if ($active->exists()) {
                return false;
            }
            $rows = Credential::where('user_id', $user->id)->where('kind', 'backup_code')
                ->whereNotNull('expires_at')->lockForUpdate()->get();
            if ($rows->count() !== self::COUNT || $rows->contains(fn (Credential $row): bool => ! $row->expires_at->isFuture())) {
                return false;
            }
            Credential::whereIn('id', $rows->pluck('id')->all())->update(['expires_at' => null]);
            AuthEvents::record($user, AuthenticationOutcome::BackupCodesAcknowledged);

            return true;
        });
    }

    public function recover(User $user, #[\SensitiveParameter] string $code): bool
    {
        return DB::transaction(function () use ($user, $code): bool {
            $this->lock($user);
            $normalized = $this->normalize($code);
            $match = $normalized === null ? null : Credential::where('user_id', $user->id)
                ->where('kind', 'backup_code')
                ->where('lookup_digest', $this->digest($user, $normalized))
                ->whereNull('expires_at')
                ->lockForUpdate()
                ->first();
            if (! $match) {
                AuthEvents::record($user, AuthenticationOutcome::BackupCodeRejected);

                return false;
            }
            Credential::where('user_id', $user->id)->where('kind', 'backup_code')->delete();
            Credential::where('user_id', $user->id)->where('kind', 'totp')->delete();
            AuthEvents::record($user, AuthenticationOutcome::BackupCodeAccepted);

            return true;
        });
    }

    public function remaining(User $user): int
    {
        return Credential::where('user_id', $user->id)->where('kind', 'backup_code')->whereNull('expires_at')->count();
    }

    public function hasActive(User $user): bool
    {
        return $this->remaining($user) > 0;
    }

    /** @return list<string> */
    private function replace(User $user, ?\DateTimeInterface $expiresAt): array
    {
        Credential::where('user_id', $user->id)->where('kind', 'backup_code')->delete();
        $codes = [];
        for ($index = 0; $index < self::COUNT; $index++) {
            $code = $this->generate();
            $codes[] = $code;
            Credential::forceCreate([
                'user_id' => $user->id,
                'kind' => 'backup_code',
                'protected_value' => $this->protected($user, (string) $this->normalize($code)),
                'expires_at' => $expiresAt,
            ]);
        }

        return $codes;
    }

    private function generate(): string
    {
        $raw = '';
        for ($index = 0; $index < self::LENGTH; $index++) {
            $raw .= self::ALPHABET[random_int(0, strlen(self::ALPHABET) - 1)];
        }

        return implode('-', str_split($raw, 4));
    }

    private function normalize(#[\SensitiveParameter] string $code): ?string
    {
        $compact = strtoupper((string) preg_replace('/[^A-Za-z0-9]/', '', $code));

        return strlen($compact) === self::LENGTH ? $compact : null;
    }

    private function protected(User $user, string $normalized): string
    {
        return hash_hmac('sha256', $user->id.':'.$normalized, (string) config('app.key'));
    }

    private function digest(User $user, string $normalized): string
    {
        return hash('sha256', $this->protected($user, $normalized));
    }

    private function lock(User $user): void
    {
        User::whereKey($user->id)->lockForUpdate()->firstOrFail();
    }
}
