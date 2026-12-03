<?php

namespace App\Http\Requests\Lecturer;

use App\Enums\AccountStatus;
use App\Models\ClassSession;
use App\Models\User;
use App\Policies\LearningPolicy;
use Illuminate\Foundation\Http\FormRequest;

final class AttachRecordingRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();
        $session = $this->route('session');
        if (! $user instanceof User || $user->status !== AccountStatus::Active || ! $session instanceof ClassSession) {
            return false;
        }

        return app(LearningPolicy::class)->allocated($user->id, $session->offering()->firstOrFail());
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return ['recordingMaterialId' => ['required', 'uuid']];
    }
}
