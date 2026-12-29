<?php

namespace App\Services\Security;

use App\Models\User;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use JsonException;

final class BackupCodeHandoff
{
    private const ONBOARDING_KEY = 'security.backup_codes';

    private const REGENERATED_KEY = 'security.regenerated_backup_codes';

    /** @param list<string> $codes */
    public function put(Request $request, User $user, array $codes, int $expiresAt): void
    {
        $request->session()->put(self::ONBOARDING_KEY, $this->seal([
            'user_id' => $user->id,
            'expires_at' => $expiresAt,
            'codes' => $codes,
        ]));
    }

    /** @return array{codes: list<string>, expires_at: int}|null */
    public function pull(Request $request, User $user): ?array
    {
        $data = $this->open($request->session()->get(self::ONBOARDING_KEY));
        if (! is_array($data)
            || ($data['user_id'] ?? null) !== $user->id
            || ! is_int($data['expires_at'] ?? null)
            || $data['expires_at'] <= now()->timestamp
            || ! $this->validCodes($data['codes'] ?? null)) {
            $this->forget($request);

            return null;
        }

        return ['codes' => $data['codes'], 'expires_at' => $data['expires_at']];
    }

    public function forget(Request $request): void
    {
        $request->session()->forget(self::ONBOARDING_KEY);
    }

    /** @param list<string> $codes */
    public function putRegenerated(Request $request, User $user, array $codes): void
    {
        $request->session()->put(self::REGENERATED_KEY, $this->seal([
            'user_id' => $user->id,
            'codes' => $codes,
        ]));
    }

    /** @return list<string>|null */
    public function pullRegenerated(Request $request, User $user): ?array
    {
        $data = $this->open($request->session()->pull(self::REGENERATED_KEY));
        if (! is_array($data) || ($data['user_id'] ?? null) !== $user->id || ! $this->validCodes($data['codes'] ?? null)) {
            return null;
        }

        return $data['codes'];
    }

    private function seal(array $payload): string
    {
        return Crypt::encryptString(json_encode($payload, JSON_THROW_ON_ERROR));
    }

    private function open(mixed $sealed): mixed
    {
        if (! is_string($sealed)) {
            return null;
        }
        try {
            return json_decode(Crypt::decryptString($sealed), true, 8, JSON_THROW_ON_ERROR);
        } catch (DecryptException|JsonException) {
            return null;
        }
    }

    private function validCodes(mixed $codes): bool
    {
        return is_array($codes)
            && array_is_list($codes)
            && count($codes) === BackupCodes::COUNT
            && ! array_filter($codes, fn (mixed $code): bool => ! is_string($code));
    }
}
