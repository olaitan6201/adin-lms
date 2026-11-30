<?php

namespace Tests\Feature\Insights;

use App\Enums\OperationsEvent;
use App\Services\Operations\OperationsAudit;

final class AdminOverviewServiceHealthTest extends InsightCase
{
    public function test_backup_verification_pass_rate_comes_from_recorded_evidence(): void
    {
        $admin = $this->loginAs('officer');
        $metric = fn (): ?array => collect($this->data(route('admin.overview'))['overview']['service']['metrics'])
            ->firstWhere('label', 'Backup verification pass rate');

        $this->assertNull($metric());

        foreach (['snapshot', 'snapshot', 'failed'] as $outcome) {
            OperationsAudit::record($admin, OperationsEvent::BackupEvidence, 'nightly-2026-11-26', ['outcome' => $outcome]);
        }

        $this->assertSame([
            'label' => 'Backup verification pass rate',
            'value' => '66.7 %',
            'target' => '100 %',
            'state' => 'warn',
        ], $metric());
    }
}
