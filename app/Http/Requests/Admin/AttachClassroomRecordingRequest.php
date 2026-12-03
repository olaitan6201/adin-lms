<?php

namespace App\Http\Requests\Admin;

use App\Models\LearningMaterial;
use App\Policies\ClassroomRecordingPolicy;
use Illuminate\Foundation\Http\FormRequest;

final class AttachClassroomRecordingRequest extends FormRequest
{
    public function authorize(ClassroomRecordingPolicy $policy): bool
    {
        $material = $this->route('material');
        if (! $material instanceof LearningMaterial || $this->user() === null) {
            return false;
        }
        $material->loadMissing('module.offering');

        return $policy->update($this->user(), $material->module->offering);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'moduleId' => ['required', 'uuid'],
            'name' => ['required', 'string', 'max:120'],
        ];
    }
}
