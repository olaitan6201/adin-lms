<?php

namespace App\Services\Quality;

use App\Enums\QualityAuditAction;
use App\Enums\QualityCheckState;
use App\Enums\QualityFindingState;
use App\Models\AuditLog;
use App\Models\QualityFinding;
use App\Models\QualityRun;
use App\Models\User;

/**
 * The QA desk's audit entries. Every check run, recorded finding, reopened finding and exported
 * report names the reviewer as the actor, as the desk's own footer states.
 */
final class QualityAuditTrail
{
    /** @param list<CheckRow> $rows */
    public function run(User $actor, QualityRun $run, array $rows): void
    {
        $counts = array_count_values(array_map(fn (CheckRow $row): string => $row->state->value, $rows));

        $this->write($actor, QualityAuditAction::ChecksRun, 'quality_runs:'.$run->id, [
            'sequence' => $run->sequence,
            'scope' => $run->scope,
            'checks' => count($rows),
            'pass' => $counts[QualityCheckState::Pass->value] ?? 0,
            'watch' => $counts[QualityCheckState::Watch->value] ?? 0,
            'fail' => $counts[QualityCheckState::Fail->value] ?? 0,
        ]);
    }

    /**
     * @param  list<QualityFinding>  $raised
     * @param  list<QualityFinding>  $reopened
     */
    public function findings(User $actor, array $raised, array $reopened): void
    {
        foreach ($raised as $finding) {
            $this->write($actor, QualityAuditAction::FindingRecorded, 'quality_findings:'.$finding->id, [
                'check' => $finding->check_code->value,
                'subject' => $finding->subject_key,
                'severity' => $finding->severity->value,
            ]);
        }

        foreach ($reopened as $finding) {
            $this->write($actor, QualityAuditAction::FindingReopened, 'quality_findings:'.$finding->id, [
                'check' => $finding->check_code->value,
                'subject' => $finding->subject_key,
            ]);
        }
    }

    public function export(User $actor, QualityRun $run): void
    {
        $this->write($actor, QualityAuditAction::ReportExported, 'quality_runs:'.$run->id, [
            'scope' => $run->scope,
            'sequence' => $run->sequence,
        ]);
    }

    public function decision(User $actor, QualityFinding $finding, QualityFindingState $from, string $reason): void
    {
        $this->write($actor, QualityAuditAction::FindingDecided, 'quality_findings:'.$finding->id, [
            'check' => $finding->check_code->value,
            'subject' => $finding->subject_key,
            'from' => $from->value,
            'to' => $finding->state->value,
            'reason' => $reason,
        ]);
    }

    /** @param array<string, mixed> $details */
    private function write(User $actor, QualityAuditAction $action, string $subject, array $details): void
    {
        AuditLog::forceCreate([
            'actor_id' => $actor->id,
            'subject_key' => $subject,
            'action' => $action->value,
            'occurred_at' => now(),
            'details' => $details,
        ]);
    }
}
