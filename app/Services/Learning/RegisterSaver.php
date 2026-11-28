<?php

namespace App\Services\Learning;

use App\Enums\Learning\AttendanceMethod;
use App\Enums\Learning\AttendanceStatus;
use App\Models\ClassSession;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Applies a saved register as one unit so a half-written set of marks is never visible.
 */
final class RegisterSaver
{
    public function __construct(private ClassRegister $register) {}

    /** @param  array<string, array{status: string, reason: string|null}>  $marks */
    public function save(ClassSession $session, User $recorder, array $marks): void
    {
        $offering = $session->offering()->firstOrFail();

        DB::transaction(function () use ($marks, $offering, $recorder, $session): void {
            foreach ($marks as $userId => $mark) {
                $this->register->record(
                    $offering,
                    $session,
                    $recorder,
                    $userId,
                    AttendanceStatus::from($mark['status']),
                    AttendanceMethod::Manual,
                    $mark['reason'],
                );
            }
        });
    }
}
