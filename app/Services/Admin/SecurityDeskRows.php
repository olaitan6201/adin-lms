<?php

namespace App\Services\Admin;

use App\Enums\AuthenticationOutcome;
use App\Models\AuthSession;
use App\Models\LoginEvent;

/**
 * Security feed for the administration desk: authentication events from the
 * login ledger inside the 24-hour window, plus the live session count.
 */
final class SecurityDeskRows
{
    private const MONITORED = [
        AuthenticationOutcome::PasswordFailed,
        AuthenticationOutcome::ChallengeFailed,
        AuthenticationOutcome::SessionRevoked,
        AuthenticationOutcome::SessionExpired,
    ];

    /** @return array<int, array<string, string>> */
    public function events(): array
    {
        return LoginEvent::with('user:id,full_name')
            ->whereIn('outcome', array_map(fn (AuthenticationOutcome $case): string => $case->value, self::MONITORED))
            ->where('occurred_at', '>=', now()->subDay())
            ->orderByDesc('occurred_at')->orderByDesc('id')->limit(25)->get()
            ->map(fn (LoginEvent $event): array => [
                'id' => $event->id,
                'label' => self::label($event->outcome),
                'level' => self::level($event->outcome),
                'who' => $event->user?->full_name ?? 'Unauthenticated attempt',
                'when' => $event->occurred_at?->toIso8601String() ?? '',
            ])->all();
    }

    public function windowCount(): int
    {
        return LoginEvent::whereIn('outcome', array_map(fn (AuthenticationOutcome $case): string => $case->value, self::MONITORED))
            ->where('occurred_at', '>=', now()->subDay())->count();
    }

    public function activeSessions(): int
    {
        return AuthSession::whereNull('revoked_at')->where('expires_at', '>', now())->count();
    }

    private static function label(AuthenticationOutcome $outcome): string
    {
        return match ($outcome) {
            AuthenticationOutcome::PasswordFailed => 'Failed password check',
            AuthenticationOutcome::ChallengeFailed => 'Failed authenticator challenge',
            AuthenticationOutcome::SessionRevoked => 'Session revoked',
            default => 'Session expired',
        };
    }

    private static function level(AuthenticationOutcome $outcome): string
    {
        return match ($outcome) {
            AuthenticationOutcome::PasswordFailed, AuthenticationOutcome::ChallengeFailed => 'high',
            AuthenticationOutcome::SessionRevoked => 'medium',
            default => 'info',
        };
    }
}
