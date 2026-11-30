<?php

namespace App\Services\Operations;

use App\Enums\OperationsEvent;
use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;

final class OperationsAudit
{
    /**
     * Records name the row they changed; configuration keys name the setting itself.
     *
     * @param  array<string,int|string>  $details
     */
    public static function record(User $actor, OperationsEvent $action, Model|string $subject, array $details = []): AuditLog
    {
        return AuditLog::forceCreate([
            'actor_id' => $actor->id,
            'action' => $action->value,
            'subject_key' => $subject instanceof Model ? AuditLog::subject($subject) : $subject,
            'occurred_at' => now(),
            'details' => $details,
        ]);
    }
}
