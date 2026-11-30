<?php

namespace App\Services\Operations;

use App\Enums\OperationsEvent;
use App\Enums\PrivacyOperation;
use App\Models\PrivacyApprovalReceipt;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * The approval lifecycle of the data-protection desk. An approval is a record an officer holds and a
 * second officer spends; the audit ledger only describes what happened and never decides it.
 */
final class PrivacyCases
{
    /** Approval receipts offered to one officer for one subject. */
    private const OPTION_LIMIT = 20;

    public function __construct(private ConsentRegister $register, private PrivacyActions $actions) {}

    public function approve(User $operator, User $subject, PrivacyOperation $operation, string $reference): PrivacyApprovalReceipt
    {
        abort_if($operator->is($subject), 403);

        if ($operation === PrivacyOperation::RegistrationExtract) {
            $this->actions->requireVerifiedCase($subject, $reference);
        }

        $days = null;
        if ($operation === PrivacyOperation::Purge) {
            $days = $this->register->days();
            abort_if($days === null, 409, 'No retention period configured.');
        }

        $receipt = $this->record($operator, $subject, $operation, $reference, $days);
        $details = ['operation' => $operation->value, 'reference' => $reference, 'receipt' => $receipt->id];
        OperationsAudit::record($operator, OperationsEvent::PrivacyApproved, $subject->id, $days === null ? $details : $details + ['days' => $days]);

        return $receipt;
    }

    /** @return array<string,mixed> */
    public function execute(User $operator, User $subject, string $receiptId, string $reference): array
    {
        return DB::transaction(function () use ($operator, $subject, $receiptId, $reference): array {
            $receipt = $this->lockExecutable($operator, $subject, $receiptId);
            if ($receipt->reference !== $reference) {
                throw ValidationException::withMessages(['reference' => 'Enter the case reference recorded on this approval receipt.']);
            }

            $operation = $receipt->approvedOperation;
            abort_if($operation === null, 409, 'Unrecognised privacy approval.');
            $locked = User::whereKey($subject->id)->lockForUpdate()->firstOrFail();
            $result = $this->actions->run($operation, $locked, $receipt);
            $receipt->markSpent($operator);
            OperationsAudit::record($operator, OperationsEvent::PrivacyExecuted, $subject->id, [
                'operation' => $operation->value, 'receipt' => $receipt->id,
            ]);

            return $result;
        });
    }

    /**
     * Receipts this officer may still execute: recorded for the subject by a different officer and
     * inside the approval window. Mirrors {@see self::lockExecutable()} so the desk only ever offers
     * a reference the execution guard would accept.
     *
     * @return Collection<int, PrivacyApprovalReceipt>
     */
    public function executableApprovals(User $operator, User $subject): Collection
    {
        return PrivacyApprovalReceipt::query()
            ->with('recorder:id,full_name')
            ->awaiting($subject->id)
            ->where('recorded_by', '!=', $operator->id)
            ->where('recorded_at', '>=', now()->subDay())
            ->orderByDesc('recorded_at')
            ->limit(self::OPTION_LIMIT)
            ->get();
    }

    /**
     * The insert runs inside its own savepoint so a replayed approval is refused without aborting the
     * surrounding transaction: once a statement fails, PostgreSQL rejects every later statement in the
     * block, which would turn a 409 reply into a connection error.
     */
    private function record(User $operator, User $subject, PrivacyOperation $operation, string $reference, ?int $days): PrivacyApprovalReceipt
    {
        try {
            return DB::transaction(fn (): PrivacyApprovalReceipt => PrivacyApprovalReceipt::forceCreate([
                'subject_id' => $subject->id,
                'operation' => $operation->value,
                'reference' => $reference,
                'recorded_by' => $operator->id,
                'recorded_at' => now(),
                'retention_days' => $days,
            ]));
        } catch (UniqueConstraintViolationException $replay) {
            abort(409, 'An approval receipt for this case and scope is still waiting to be executed.');
        }
    }

    /**
     * Recorder and executor are both account identifiers on this record, so the four-eyes rule can
     * never be met, or avoided, by a value that merely looks like another kind of identifier.
     */
    private function lockExecutable(User $operator, User $subject, string $receiptId): PrivacyApprovalReceipt
    {
        $receipt = PrivacyApprovalReceipt::query()
            ->whereKey($receiptId)
            ->where('subject_id', $subject->id)
            ->lockForUpdate()
            ->firstOrFail();

        abort_if($receipt->recorded_by === $operator->id || $operator->is($subject), 403);
        abort_if($receipt->executed_at !== null, 409, 'Already executed.');
        abort_if($receipt->recorded_at->lt(now()->subDay()), 409, 'Approval expired.');

        return $receipt;
    }
}
