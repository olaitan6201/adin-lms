<?php

namespace App\Services\Insights;

use App\Enums\BackupOutcome;
use Illuminate\Support\Carbon;

/**
 * The Service health card in prototype order. Every row is measured on this host
 * or derived from its own records; monthly availability stays unmeasured until an
 * uptime monitor records a reading.
 */
final class AdminOverviewHealth
{
    public function __construct(private ServiceHealthReadings $readings) {}

    /**
     * @return array{
     *     subtitle: string,
     *     metrics: list<array{label: string, value: string, target: string, state: string}>,
     *     backup: array{title: string, note: string}
     * }
     */
    public function summary(): array
    {
        $readings = $this->readings->take();
        $metrics = [
            $this->metric(
                'Database probe',
                "{$readings['probe_ms']} ms",
                "≤ {$readings['probe_target_ms']} ms",
                $readings['probe_ms'] <= $readings['probe_target_ms'],
            ),
            $this->metric('Search response (p95)', $this->response($readings['search_ms']), '< 1 s', $readings['search_ms'] < 1000),
            $this->metric(
                'Peak CBT submission throughput',
                "{$readings['peak_submissions']} / min",
                '350 / min',
                $readings['peak_submissions'] >= 350,
            ),
            $this->metric('Monthly availability', '—', '99.5 %', null),
        ];

        if ($readings['pass_rate'] !== null) {
            $metrics[] = $this->metric(
                'Backup verification pass rate',
                $readings['pass_rate']['value'],
                '100 %',
                $readings['pass_rate']['complete'],
            );
        }

        $metrics[] = $this->metric('Storage consumed', "{$readings['storage_percent']} %", '< 80 %', $readings['storage_percent'] < 80);

        return [
            'subtitle' => 'Measured against the operational targets recorded for this host',
            'metrics' => $metrics,
            'backup' => $this->backup($readings['backup'], $readings['receipts']),
        ];
    }

    private function response(float $milliseconds): string
    {
        if ($milliseconds >= 1000) {
            return number_format($milliseconds / 1000, 2).' s';
        }

        return $milliseconds >= 10 ? (int) round($milliseconds).' ms' : '< 10 ms';
    }

    /** @return array{label: string, value: string, target: string, state: string} */
    private function metric(string $label, string $value, string $target, ?bool $onTarget): array
    {
        $state = match ($onTarget) {
            null => 'unknown',
            true => 'good',
            false => 'warn',
        };

        return ['label' => $label, 'value' => $value, 'target' => $target, 'state' => $state];
    }

    /**
     * @param  array{state: string, finished_at?: string, overdue?: bool|null}  $reading
     * @param  iterable<array{outcome: string, time: string}>  $receipts
     * @return array{title: string, note: string}
     */
    private function backup(array $reading, iterable $receipts): array
    {
        if (in_array($reading['state'], [BackupOutcome::Snapshot->value, BackupOutcome::Failed->value], true)) {
            return ['title' => 'Nightly backup', 'note' => $this->verified($reading)];
        }

        $latest = collect($receipts)->first(
            fn (array $receipt): bool => in_array($receipt['outcome'], [BackupOutcome::Snapshot->value, BackupOutcome::Failed->value], true),
        );
        if ($latest !== null) {
            $at = Carbon::parse($latest['time'], 'UTC')->format('j M Y, H:i');
            $verdict = $latest['outcome'] === BackupOutcome::Failed->value ? 'verification failed' : 'verification passed';

            return ['title' => 'Nightly backup', 'note' => "Last recorded run {$at} UTC, {$verdict}."];
        }

        $note = match ($reading['state']) {
            'not_configured' => 'Backup monitoring is not configured on this host.',
            default => 'No recent backup status is available.',
        };

        return ['title' => 'Nightly backup', 'note' => $note];
    }

    /** @param array{finished_at?: string, overdue?: bool|null} $reading */
    private function verified(array $reading): string
    {
        $at = Carbon::parse($reading['finished_at'], 'UTC')->utc()->format('j M Y, H:i');
        $suffix = ($reading['overdue'] ?? false) ? ' Overdue against the backup target.' : '';

        return "Last verified snapshot {$at} UTC.{$suffix}";
    }
}
