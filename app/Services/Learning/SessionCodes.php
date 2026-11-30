<?php

namespace App\Services\Learning;

use App\Enums\Learning\ClassStatus;
use App\Enums\Learning\LearningEvent;
use App\Models\AuditLog;
use App\Models\ClassSession;
use App\Models\User;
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

        return $session->session_code ?? $this->issue($session);
    }

    public function rotate(ClassSession $session, ?User $actor): string
    {
        abort_if($session->status === ClassStatus::Cancelled, 409);
        $superseded = $session->session_code !== null;
        $code = $this->issue($session);
        if ($superseded) {
            $this->audit($session, $actor);
        }

        return $code;
    }

    private function issue(ClassSession $session): string
    {
        $session->loadMissing('offering.curriculumCourse.course:id,code');
        $session->forceFill(['session_code' => $this->code($session)])->save();

        return $session->session_code;
    }

    /**
     * The code itself is a short shared secret, so the trail records that it was withdrawn and
     * by whom without repeating either value.
     */
    private function audit(ClassSession $session, ?User $actor): void
    {
        new AuditLog()->forceFill([
            'subject_key' => 'classes:'.$session->id,
            'action' => LearningEvent::CheckInCodeRotated->value,
            'actor_id' => $actor?->id,
            'occurred_at' => now(),
            'details' => ['class' => $session->title],
        ])->save();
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
