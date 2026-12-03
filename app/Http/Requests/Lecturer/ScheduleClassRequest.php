<?php

namespace App\Http\Requests\Lecturer;

use App\Enums\AccountStatus;
use App\Http\Requests\Admin\ScheduleClassRequest as BaseScheduleClassRequest;
use App\Models\ClassSession;
use App\Models\Offering;
use App\Models\User;
use App\Policies\LearningPolicy;

/**
 * The lecturer schedules and edits classes only in an offering they teach.
 */
final class ScheduleClassRequest extends BaseScheduleClassRequest
{
    public function authorize(): bool
    {
        $user = $this->user();
        if (! $user instanceof User || $user->status !== AccountStatus::Active) {
            return false;
        }

        $policy = app(LearningPolicy::class);
        $session = $this->route('session');
        if ($session instanceof ClassSession && ! $policy->allocated($user->id, $session->offering()->firstOrFail())) {
            return false;
        }

        $offering = Offering::query()
            ->where('external_offering_id', (string) $this->input('offering'))
            ->first();

        return $offering !== null && $policy->allocated($user->id, $offering);
    }
}
