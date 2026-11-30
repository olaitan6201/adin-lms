<?php

namespace App\Services\Learning;

use App\Enums\ContentUploadAction;
use App\Models\AuditLog;

/**
 * Upload rejections recorded by UploadAllowList::guard(). The content desk shows these as evidence
 * that the allow list is enforced server side: the rows are the audit trail written before a
 * rejected file was ever stored, not a client-side list.
 */
final class ContentUploadLedger
{
    private const LIMIT = 25;

    /** @return list<array{file: string, extension: string, reason: string, by: string|null, at: string|null}> */
    public function recent(): array
    {
        return AuditLog::query()
            ->where('action', ContentUploadAction::UploadRejected->value)
            ->latest('occurred_at')
            ->limit(self::LIMIT)
            ->with('actor:id,full_name')
            ->get()
            ->map(fn (AuditLog $log): array => $this->row($log))
            ->all();
    }

    /** @return array{file: string, extension: string, reason: string, by: string|null, at: string|null} */
    private function row(AuditLog $log): array
    {
        $details = is_array($log->details) ? $log->details : [];

        return [
            'file' => (string) ($details['filename'] ?? 'unnamed upload'),
            'extension' => (string) ($details['extension'] ?? ''),
            'reason' => (string) ($details['reason'] ?? 'rejected'),
            'by' => $log->actor?->full_name,
            'at' => $log->occurred_at?->toIso8601String(),
        ];
    }
}
