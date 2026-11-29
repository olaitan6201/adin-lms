<?php

namespace App\Services\Admin;

use App\Enums\Assessment\IntegrityEvent;
use App\Models\AuditLog;
use App\Models\Examination;

/**
 * Integrity and invigilation events recorded for sittings, newest first.
 */
final class CbtIntegrityLog
{
    /** @return list<array<string, mixed>> */
    public function latest(int $limit = 25): array
    {
        $actions = array_map(fn (IntegrityEvent $event): string => $event->value, IntegrityEvent::cases());
        $logs = AuditLog::query()
            ->whereIn('action', $actions)
            ->with(['actor:id,full_name', 'attempt:id,exam_id'])
            ->orderByDesc('occurred_at')
            ->limit($limit)
            ->get();
        $examIds = $logs->map(function (AuditLog $log): ?string {
            if ($log->attempt?->exam_id) {
                return $log->attempt->exam_id;
            }

            return in_array($log->action, [IntegrityEvent::PolicySet->value, IntegrityEvent::PageHidden->value], true)
                ? $log->subject_key
                : null;
        })->filter()->unique();
        $titles = Examination::query()
            ->whereIn('id', $examIds)
            ->with('item:id,title')
            ->get()
            ->mapWithKeys(fn (Examination $exam): array => [$exam->id => $exam->item?->title]);

        return $logs->map(function (AuditLog $log) use ($titles): array {
            $examId = $log->attempt?->exam_id
                ?? (in_array($log->action, [IntegrityEvent::PolicySet->value, IntegrityEvent::PageHidden->value], true)
                    ? $log->subject_key
                    : null);

            return [
                'time' => $log->occurred_at->timezone(config('app.timezone'))->format('d M, H:i'),
                'event' => $this->label($log->action),
                'actor' => $log->actor?->full_name ?? 'System',
                'level' => match ($log->action) {
                    IntegrityEvent::PageHidden->value => 'warn',
                    IntegrityEvent::Reviewed->value => 'ok',
                    default => 'info',
                },
                'exam' => $titles[$examId] ?? null,
            ];
        })->all();
    }

    private function label(string $action): string
    {
        return match ($action) {
            IntegrityEvent::PolicySet->value => 'Integrity policy updated',
            IntegrityEvent::PageHidden->value => 'Focus change detected',
            IntegrityEvent::Reviewed->value => 'Integrity signal reviewed',
            default => 'Integrity event',
        };
    }
}
