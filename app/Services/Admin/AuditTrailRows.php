<?php

namespace App\Services\Admin;

use App\Models\AuditLog;
use Illuminate\Support\Collection;

/**
 * Audit trail rows for the administration desk and the CSV the header action
 * exports. Reads only the existing audit_logs ledger; nothing is synthesised.
 */
final class AuditTrailRows
{
    private const EXPORT_LIMIT = 5000;

    /** @return array<int, array<string, string>> */
    public function rows(): array
    {
        return $this->query(25)->map($this->row(...))->all();
    }

    public function total(): int
    {
        return AuditLog::count();
    }

    public function csv(): string
    {
        $handle = fopen('php://temp', 'rb+');
        fputcsv($handle, ['occurred_at', 'actor', 'action', 'subject', 'details']);
        foreach ($this->query(self::EXPORT_LIMIT) as $entry) {
            fputcsv($handle, [
                $entry->occurred_at?->toIso8601String() ?? '',
                $entry->actor?->full_name ?? 'System',
                $entry->action,
                $entry->subject_key,
                json_encode($entry->details ?? [], JSON_UNESCAPED_SLASHES),
            ]);
        }
        rewind($handle);
        $contents = stream_get_contents($handle);
        fclose($handle);

        return (string) $contents;
    }

    /** @return Collection<int, AuditLog> */
    private function query(int $limit): Collection
    {
        return AuditLog::with('actor:id,full_name')
            ->orderByDesc('occurred_at')->orderByDesc('id')->limit($limit)->get();
    }

    /** @return array<string, string> */
    private function row(AuditLog $entry): array
    {
        return [
            'id' => $entry->id,
            'when' => $entry->occurred_at?->toIso8601String() ?? '',
            'who' => $entry->actor?->full_name ?? 'System',
            'action' => $entry->action,
            'subject' => $entry->subject_key,
            'detail' => collect($entry->details ?? [])->map(
                fn ($value, $key): string => "{$key}=".(is_scalar($value) || $value === null ? (string) $value : json_encode($value))
            )->implode(' · '),
        ];
    }
}
