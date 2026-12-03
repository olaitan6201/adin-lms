<?php

namespace App\Http\Resources\Lecturer;

use App\Http\Resources\Admin\ClassroomSessionResource as BaseClassroomSessionResource;
use App\Models\LearningMaterial;

/**
 * The lecturer's view of a class: the same row as the admin desk, with resource and register
 * links that stay inside the lecturer's allocated surface.
 */
final class ClassroomSessionResource extends BaseClassroomSessionResource
{
    protected function contentUrl(): ?string
    {
        return null;
    }

    protected function recordingUrl(LearningMaterial $material): string
    {
        return route('lecturer.courses.show', ['offering' => $this->offering_id], absolute: false)
            .'?tab=resources&module='.$material->module_id.'&q='.urlencode($material->title);
    }

    protected function recordingLookupUrl(): string
    {
        return route('lecturer.classroom.recordings', ['offering' => $this->offering_id], absolute: false);
    }

    /** @return array{attendanceUrl: null, attendanceDataUrl: string|null} */
    protected function attendanceLinks(): array
    {
        return [
            'attendanceUrl' => null,
            'attendanceDataUrl' => $this->attendance
                ? route('lecturer.classroom.register.data', ['session' => $this->id], absolute: false)
                : null,
        ];
    }

    /** @return array<string, string|null> */
    protected function extraLinks(): array
    {
        return ['attachUrl' => route('lecturer.classroom.attach', ['session' => $this->id], absolute: false)];
    }
}
