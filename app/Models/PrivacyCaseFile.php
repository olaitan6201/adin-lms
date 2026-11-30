<?php

namespace App\Models;

use App\Enums\OperationsEvent;
use App\Enums\PrivacyCaseKind;
use App\Enums\PrivacyCaseStage;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

final class PrivacyCaseFile extends DomainModel
{
    protected function casts(): array
    {
        return ['kind' => PrivacyCaseKind::class, 'stage' => PrivacyCaseStage::class];
    }

    /** Advance receipts recorded against this case, oldest first. */
    public function receipts(): Builder
    {
        return AuditLog::where('subject_key', AuditLog::subject($this))
            ->where('action', OperationsEvent::CaseAdvanced->value)
            ->orderBy('occurred_at')->orderBy('id');
    }

    /** The officer who opened the case and owns follow-up. */
    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_id');
    }
}
