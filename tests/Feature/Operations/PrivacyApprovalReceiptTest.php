<?php

namespace Tests\Feature\Operations;

use App\Models\AuditLog;
use App\Models\PrivacyApprovalReceipt;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\PrivacyDesk;
use Tests\TestCase;

/**
 * D-03: an approval is its own record. The identity that decides who may run a privacy action is the
 * receipt, never a value that merely looks like an account identifier, and it can only be spent once.
 */
class PrivacyApprovalReceiptTest extends TestCase
{
    use PrivacyDesk, RefreshDatabase;

    public function test_a_chosen_receipt_executes_the_approval_it_names_and_audits_the_account(): void
    {
        $subject = User::factory()->create();
        $recorder = $this->operator();
        $receipt = $this->approval($subject->id, 'export', 'CASE-03');
        $executor = $this->operator();
        $this->postJson($this->executePath($subject->id, $receipt), [
            'reference' => 'CASE-03', 'approval' => $receipt, 'subject' => $subject->id,
        ])->assertOk()->assertJsonPath('account.id', $subject->id);

        $record = PrivacyApprovalReceipt::findOrFail($receipt);
        $this->assertSame($subject->id, $record->subject_id);
        $this->assertSame($recorder->id, $record->recorded_by);
        $this->assertSame($executor->id, $record->executed_by);
        $this->assertDatabaseHas('audit_logs', [
            'actor_id' => $recorder->id, 'action' => 'privacy.approved', 'subject_key' => 'users:'.$subject->id,
        ]);
        $this->assertDatabaseHas('audit_logs', [
            'actor_id' => $executor->id, 'action' => 'privacy.executed', 'subject_key' => 'users:'.$subject->id,
        ]);
        $this->assertSame($receipt, $this->auditDetail('privacy.executed', 'receipt'));
    }

    public function test_a_receipt_recorded_for_another_account_cannot_be_executed_here(): void
    {
        $subject = User::factory()->create();
        $this->operator();
        $receipt = $this->approval($subject->id, 'export', 'CASE-02');
        $this->operator();
        $this->postJson($this->executePath(User::factory()->create()->id, $receipt), ['reference' => 'CASE-02'])
            ->assertNotFound();
        $this->postJson($this->executePath($subject->id, self::ABSENT), ['reference' => 'CASE-02'])->assertNotFound();
        $this->assertDatabaseMissing('audit_logs', ['action' => 'privacy.executed']);
    }

    public function test_the_officer_who_records_a_receipt_cannot_spend_it_however_it_is_keyed(): void
    {
        $subject = User::factory()->create();
        $recorder = $this->operator();
        $recorded = $this->approval($subject->id, 'export', 'CASE-FOUR-EYES');
        $mirror = $this->receipt($subject->id, $recorder->id, 'export', 'CASE-MIRROR', $recorder->id);
        $this->postJson($this->executePath($subject->id, $recorded), ['reference' => 'CASE-FOUR-EYES'])->assertForbidden();
        $this->postJson($this->executePath($subject->id, $mirror), ['reference' => 'CASE-MIRROR'])->assertForbidden();

        $executor = $this->operator();
        $this->postJson($this->executePath($subject->id, $mirror), ['reference' => 'CASE-MIRROR'])->assertOk();
        $this->assertSame($executor->id, PrivacyApprovalReceipt::findOrFail($mirror)->executed_by);
        $this->postJson($this->executePath($subject->id, $recorded), ['reference' => 'CASE-FOUR-EYES'])->assertOk();
    }

    public function test_a_ledger_row_naming_the_receipt_neither_opens_closes_nor_grants_an_approval(): void
    {
        $subject = User::factory()->create();
        $recorder = $this->operator();
        $receipt = $this->approval($subject->id, 'export', 'CASE-ECHO');
        $this->acting($recorder);
        foreach (['privacy.approved', 'privacy.executed'] as $action) {
            AuditLog::forceCreate([
                'actor_id' => $recorder->id, 'action' => $action, 'subject_key' => $receipt, 'occurred_at' => now(),
            ]);
        }

        $this->postJson($this->executePath($subject->id, $receipt), ['reference' => 'CASE-ECHO'])->assertForbidden();
        $this->approvals($subject, 'Export')->assertOk()->assertJsonPath('options', []);
        $this->assertDatabaseHas('privacy_approval_receipts', ['id' => $receipt, 'executed_by' => null]);
    }

    public function test_replaying_an_approval_records_one_receipt_and_replaying_an_execution_runs_once(): void
    {
        $subject = User::factory()->create();
        $this->operator();
        $first = $this->postJson($this->approvePath($subject->id), [
            'operation' => 'export', 'reference' => 'CASE-REPLAY',
        ])->assertCreated()->json('approval');
        $this->postJson($this->approvePath($subject->id), [
            'operation' => 'export', 'reference' => 'CASE-REPLAY',
        ])->assertConflict();
        $this->assertDatabaseCount('privacy_approval_receipts', 1);

        $this->operator();
        $this->postJson($this->executePath($subject->id, $first), ['reference' => 'CASE-REPLAY'])->assertOk();
        $this->postJson($this->executePath($subject->id, $first), ['reference' => 'CASE-REPLAY'])->assertConflict();
        $this->assertSame(1, AuditLog::where('action', 'privacy.executed')->count());

        $this->operator();
        $again = $this->postJson($this->approvePath($subject->id), [
            'operation' => 'export', 'reference' => 'CASE-REPLAY',
        ])->assertCreated()->json('approval');
        $this->assertNotSame($first, $again);
        $this->assertDatabaseCount('privacy_approval_receipts', 2);
    }

    private function auditDetail(string $action, string $key): ?string
    {
        $details = AuditLog::query()->where('action', $action)->latest('occurred_at')->value('details');

        return is_array($details) ? ($details[$key] ?? null) : null;
    }
}
