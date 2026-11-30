<?php

namespace App\Models;

use App\Enums\PrivacyOperation;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * The approval an officer records before a second officer runs a privacy action. The ledger row for
 * the same decision stays append-only; this record owns the lifecycle: who asked, who acted, and the
 * retention period that was in force when the approval was given.
 */
class PrivacyApprovalReceipt extends DomainModel
{
    protected $table = 'privacy_approval_receipts';

    public $timestamps = false;

    protected function casts(): array
    {
        return [
            'recorded_at' => 'immutable_datetime',
            'executed_at' => 'immutable_datetime',
            'retention_days' => 'integer',
        ];
    }

    public function subject(): BelongsTo
    {
        return $this->belongsTo(User::class, 'subject_id');
    }

    /**
     * Receipts recorded for one account that a second officer may still execute. The desk search and
     * the submitted-reference revalidation both read this scope so they cannot drift apart.
     *
     * @param  Builder<self>  $query
     */
    public function scopeAwaiting(Builder $query, string $subjectId): void
    {
        $query->where('subject_id', $subjectId)->whereNull('executed_at');
    }

    public function recorder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }

    public function executor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'executed_by');
    }

    /**
     * The stored scope as a case, or null when the record predates the current scope list. A retired
     * value must never reach a destructive action, so nothing here trusts the column.
     */
    protected function approvedOperation(): Attribute
    {
        return Attribute::get(
            fn (): ?PrivacyOperation => PrivacyOperation::tryFrom((string) $this->attributes['operation']),
        )->withoutObjectCaching();
    }

    /**
     * The identity of an approval that has not been spent: one subject, one scope, one case reference.
     */
    public static function openToken(string $subjectId, PrivacyOperation|string $operation, string $reference): string
    {
        $scope = $operation instanceof PrivacyOperation ? $operation->value : $operation;

        return $subjectId.':'.$scope.':'.$reference;
    }

    /**
     * Spend the receipt: it can no longer be executed, and the case may be approved again later.
     */
    public function markSpent(User $executor): void
    {
        $this->forceFill(['executed_by' => $executor->id, 'executed_at' => now(), 'open_token' => null])->save();
    }

    protected static function booted(): void
    {
        static::creating(function (self $receipt): void {
            $receipt->setAttribute('open_token', self::openToken(
                (string) $receipt->subject_id,
                (string) $receipt->operation,
                (string) $receipt->reference,
            ));
        });
    }
}
