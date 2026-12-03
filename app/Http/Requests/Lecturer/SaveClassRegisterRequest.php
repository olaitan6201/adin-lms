<?php

namespace App\Http\Requests\Lecturer;

use App\Enums\AccountStatus;
use App\Http\Requests\Admin\SaveClassRegisterRequest as BaseSaveClassRegister;
use App\Models\ClassSession;
use App\Models\User;
use App\Policies\LearningPolicy;

/**
 * The register of a class in an offering the lecturer teaches.
 */
final class SaveClassRegisterRequest extends BaseSaveClassRegister
{
    public function authorize(): bool
    {
        $user = $this->user();
        $session = $this->route('session');
        if (! $user instanceof User || $user->status !== AccountStatus::Active) {
            return false;
        }

        $session = $session instanceof ClassSession ? $session : ClassSession::query()->find($session);
        if ($session === null) {
            return false;
        }

        return app(LearningPolicy::class)->allocated($user->id, $session->offering()->firstOrFail());
    }
}
