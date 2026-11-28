<?php

namespace App\Services\Learning;

use App\Enums\Learning\ClassStatus;
use App\Models\ClassSession;
use Illuminate\Support\Str;

/**
 * Allocates the check-in code an officer shares for a class session.
 */
final class SessionCodes
{
    public function ensure(ClassSession $session): ?string
    {
        if ($session->status === ClassStatus::Cancelled) {
            return null;
        }

        return $session->session_code ?? $this->rotate($session);
    }

    public function rotate(ClassSession $session): string
    {
        abort_if($session->status === ClassStatus::Cancelled, 409);
        $session->loadMissing('offering.curriculumCourse.course:id,code');
        $session->forceFill(['session_code' => $this->code($session)])->save();

        return $session->session_code;
    }

    private function code(ClassSession $session): string
    {
        return $this->prefix($session).'-'.Str::upper(Str::random(6));
    }

    private function prefix(ClassSession $session): string
    {
        $source = $session->offering?->curriculumCourse?->course?->code
            ?? $session->offering?->external_offering_id
            ?? '';
        $prefix = Str::upper(preg_replace('/[^A-Za-z0-9]/', '', $source) ?? '');

        return $prefix === '' ? 'CLASS' : Str::limit($prefix, 12, '');
    }
}
