<?php

namespace Tests\Support;

use App\Models\PrivacyApprovalReceipt;
use App\Models\User;
use Illuminate\Testing\TestResponse;

/**
 * Request-level pieces the data-protection desk tests share: the server-owned targets the desk hands
 * out, plus approval receipts written through the desk or straight onto the record.
 */
trait PrivacyDesk
{
    use OperationsAccess, ScopedGrants;

    private const ABSENT = '11111111-1111-4111-8111-111111111111';

    /** Record a receipt through the desk and return the identifier it hands back. */
    private function approval(string $subject, string $operation, string $reference): string
    {
        return $this->postJson($this->approvePath($subject), [
            'operation' => $operation, 'reference' => $reference,
        ])->assertCreated()->json('approval');
    }

    /** Place a receipt directly on the record, which is how a retired or hand-written value appears. */
    private function receipt(
        string $subject,
        string $recorder,
        string $operation,
        string $reference,
        ?string $id = null,
    ): string {
        $attributes = [
            'subject_id' => $subject,
            'operation' => $operation,
            'reference' => $reference,
            'recorded_by' => $recorder,
            'recorded_at' => now(),
        ];

        if ($id !== null) {
            $attributes['id'] = $id;
        }

        return PrivacyApprovalReceipt::forceCreate($attributes)->id;
    }

    private function spend(string $receipt, User $executor): PrivacyApprovalReceipt
    {
        $record = PrivacyApprovalReceipt::findOrFail($receipt);
        $record->markSpent($executor);

        return $record;
    }

    private function acting(User $actor): void
    {
        $this->actingAs($actor)->withSession(['security.mfa_user' => $actor->id]);
    }

    private function approvePath(string $subject): string
    {
        return route('operations.approve', ['subject' => $subject], false);
    }

    private function executePath(string $subject, string $receipt): string
    {
        return route('operations.execute', ['subject' => $subject, 'approval' => $receipt], false);
    }

    private function approvalsPath(string $subject, string $query): string
    {
        return route('operations.privacy.approval-options', ['subject' => $subject], false).'?q='.urlencode($query);
    }

    private function approvals(User $subject, string $query): TestResponse
    {
        return $this->getJson($this->approvalsPath($subject->id, $query));
    }

    private function subjects(string $query): string
    {
        return route('operations.privacy.subject-options', ['q' => $query], false);
    }
}
