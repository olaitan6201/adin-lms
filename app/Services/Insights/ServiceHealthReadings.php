<?php

namespace App\Services\Insights;

use App\Services\Lookups\ReferenceOptions;
use App\Services\Operations\InfrastructureDesk;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Readings for the Service health card, taken on this host at request time.
 * Search latency is measured against the same reference lookup the desks use,
 * and submission throughput is derived from recorded examination attempts;
 * nothing here is seeded or stored twice.
 */
final class ServiceHealthReadings
{
    private const SEARCH_TERMS = ['ACC', 'NUR', 'LAW', 'CSC', 'BUS'];

    private const SUBMISSION_WINDOW_DAYS = 30;

    private const BYTES_PER_MIB = 1048576;

    public function __construct(
        private InfrastructureDesk $infrastructure,
        private ReferenceOptions $references,
    ) {}

    /**
     * @return array{
     *     probe_ms: float,
     *     probe_target_ms: int,
     *     search_ms: float,
     *     peak_submissions: int,
     *     storage_percent: int,
     *     pass_rate: array{value: string, complete: bool}|null,
     *     backup: array{state: string, finished_at?: string, overdue?: bool|null},
     *     receipts: iterable<array{outcome: string, time: string}>
     * }
     */
    public function take(): array
    {
        $snapshot = $this->infrastructure->snapshot();
        $settings = $snapshot['settings'];
        $budget = max(1, (int) $settings['storage_mib'] * self::BYTES_PER_MIB);

        return [
            'probe_ms' => (float) $snapshot['probe'],
            'probe_target_ms' => (int) $settings['probe_ms'],
            'search_ms' => $this->searchP95(),
            'peak_submissions' => $this->peakSubmissions(),
            'storage_percent' => (int) round((int) $snapshot['bytes'] / $budget * 100),
            'pass_rate' => $this->infrastructure->backupPassRate(),
            'backup' => $snapshot['backup'],
            'receipts' => $snapshot['receipts'],
        ];
    }

    private function searchP95(): float
    {
        $samples = [];

        foreach (self::SEARCH_TERMS as $term) {
            $started = hrtime(true);
            $this->references->offerings($term);
            $samples[] = (hrtime(true) - $started) / 1e6;
        }

        sort($samples);

        return $samples[max(0, (int) ceil(count($samples) * 0.95) - 1)];
    }

    private function peakSubmissions(): int
    {
        $buckets = [];

        DB::table('examination_attempts')
            ->whereNotNull('submitted_at')
            ->where('submitted_at', '>=', now('UTC')->subDays(self::SUBMISSION_WINDOW_DAYS))
            ->orderBy('submitted_at')
            ->pluck('submitted_at')
            ->each(function (mixed $submittedAt) use (&$buckets): void {
                $minute = Carbon::parse($submittedAt, 'UTC')->format('Y-m-d H:i');
                $buckets[$minute] = ($buckets[$minute] ?? 0) + 1;
            });

        return $buckets === [] ? 0 : max($buckets);
    }
}
