<?php

namespace App\Services\Insights;

use App\Enums\BackupOutcome;
use App\Services\Operations\InfrastructureDesk;
use Illuminate\Support\Carbon;

/**
 * Operational posture from the signals the application actually measures: the
 * database probe, stored file volume, queue state and the host's backup report.
 * Nothing here is stored twice or fabricated for display.
 */
final class AdminOverviewHealth
{
    public function __construct(private InfrastructureDesk $infrastructure) {}

    /**
     * @return array{
     *     subtitle: string,
     *     metrics: list<array{label: string, value: string, target: string, state: string}>,
     *     backup: array{title: string, note: string}
     * }
     */
    public function summary(): array
    {
        $snapshot = $this->infrastructure->snapshot();
        $settings = $snapshot['settings'];
        $probe = (float) $snapshot['probe'];
        $storage = (int) round(((int) $snapshot['bytes']) / 1048576);

        $metrics = [
            $this->metric('Database probe', "{$probe} ms", "≤ {$settings['probe_ms']} ms", $probe <= $settings['probe_ms']),
            $this->metric('Stored files', "{$storage} MiB", "{$settings['storage_mib']} MiB", $storage <= $settings['storage_mib']),
        ];

        if ($snapshot['jobs'] !== null) {
            $metrics[] = $this->metric('Queued jobs', (string) $snapshot['jobs'], '0 waiting', $snapshot['jobs'] === 0);
        }

        if ($snapshot['failed'] !== null) {
            $metrics[] = $this->metric('Failed jobs', (string) $snapshot['failed'], '0', $snapshot['failed'] === 0);
        }

        $passRate = $this->infrastructure->backupPassRate();
        if ($passRate !== null) {
            $metrics[] = $this->metric('Backup verification pass rate', $passRate['value'], '100 %', $passRate['complete']);
        }

        return [
            'subtitle' => 'Measured against the operational targets recorded for this host',
            'metrics' => $metrics,
            'backup' => $this->backup($snapshot['backup'], $snapshot['receipts']),
        ];
    }

    /** @return array{label: string, value: string, target: string, state: string} */
    private function metric(string $label, string $value, string $target, bool $onTarget): array
    {
        return ['label' => $label, 'value' => $value, 'target' => $target, 'state' => $onTarget ? 'good' : 'warn'];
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
