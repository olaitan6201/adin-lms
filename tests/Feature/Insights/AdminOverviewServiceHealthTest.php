<?php

namespace Tests\Feature\Insights;

use App\Enums\OperationsEvent;
use App\Models\File;
use App\Services\Operations\OperationsAudit;

final class AdminOverviewServiceHealthTest extends InsightCase
{
    use AssessmentFixture;

    public function test_service_card_reports_live_readings_and_leaves_availability_unmeasured(): void
    {
        $this->loginAs('officer');
        File::forceCreate([
            'object_key' => 'prototype/storage-sample',
            'filename' => 'storage-sample.zip',
            'media_type' => 'application/zip',
            'size_bytes' => 900 * 1048576,
            'checksum' => str_repeat('a', 64),
            'validation_status' => 'clean',
        ]);

        $metrics = collect($this->data(route('admin.overview'))['overview']['service']['metrics'])->keyBy('label');

        $this->assertSame(
            ['Database probe', 'Search response (p95)', 'Peak CBT submission throughput', 'Monthly availability', 'Storage consumed'],
            $metrics->keys()->all(),
        );
        $this->assertSame('< 1 s', $metrics['Search response (p95)']['target']);
        $this->assertSame('good', $metrics['Search response (p95)']['state']);
        $this->assertMatchesRegularExpression('/^(\d+ ms|< 10 ms|\d+\.\d{2} s)$/', $metrics['Search response (p95)']['value']);
        $this->assertSame('0 / min', $metrics['Peak CBT submission throughput']['value']);
        $this->assertSame('350 / min', $metrics['Peak CBT submission throughput']['target']);
        $this->assertSame('warn', $metrics['Peak CBT submission throughput']['state']);
        $this->assertSame('—', $metrics['Monthly availability']['value']);
        $this->assertSame('99.5 %', $metrics['Monthly availability']['target']);
        $this->assertSame('unknown', $metrics['Monthly availability']['state']);
        $this->assertSame('88 %', $metrics['Storage consumed']['value']);
        $this->assertSame('< 80 %', $metrics['Storage consumed']['target']);
        $this->assertSame('warn', $metrics['Storage consumed']['state']);
    }

    public function test_peak_throughput_counts_recorded_exam_submissions_by_minute(): void
    {
        $this->travelTo(now()->parse('2026-11-26 12:00:00 UTC'));
        $this->assessmentFixture($this->loginAs('ada'));
        $this->loginAs('officer');

        $throughput = collect($this->data(route('admin.overview'))['overview']['service']['metrics'])
            ->firstWhere('label', 'Peak CBT submission throughput');

        $this->assertSame('1 / min', $throughput['value']);
        $this->assertSame('warn', $throughput['state']);
    }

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
