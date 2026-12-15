<?php

namespace App\Services\Admin;

use App\Enums\Assessment\IntegrityEvent;
use App\Models\AuditLog;
use App\Models\Examination;
use App\Models\ExaminationAttempt;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;

/**
 * Integrity and invigilation events recorded for sittings, newest first.
 */
final class CbtIntegrityLog
{
    /**
     * Newest integrity events. A null sitting list is the unbounded desk; an empty list is nobody.
     *
     * @param  list<string>|null  $examIds
     * @return list<array<string, mixed>>
     */
    public function latest(?array $examIds = null, int $limit = 25): array
    {
        $actions = array_map(fn (IntegrityEvent $event): string => $event->value, IntegrityEvent::cases());
        $logs = AuditLog::query()
            ->whereIn('action', $actions)
            ->when(
                $examIds !== null,
                fn (Builder $query) => $query->where(
                    fn (Builder $scope) => $this->scopedTo($scope, $examIds),
                ),
            )
            ->with(['actor:id,full_name', 'attempt:id,exam_id'])
            ->orderByDesc('occurred_at')
            ->limit($limit)
            ->get();
        $examIds = $logs->map(fn (AuditLog $log): ?string => $this->examId($log))->filter()->unique();
        $titles = Examination::query()
            ->whereIn('id', $examIds)
            ->with('item:id,title')
            ->get()
            ->mapWithKeys(fn (Examination $exam): array => [$exam->id => $exam->item?->title]);

        return $logs->map(function (AuditLog $log) use ($titles): array {
            $examId = $this->examId($log);

            return [
                'time' => $log->occurred_at->timezone(config('app.timezone'))->format('d M, H:i'),
                'event' => $this->label($log->action),
                'actor' => $log->actor?->full_name ?? 'System',
                'level' => $this->level($log->action),
                'exam' => $titles[$examId] ?? null,
            ];
        })->all();
    }

    /**
     * Events are addressed either by the sitting they were recorded against or by the attempt they belong to.
     *
     * @param  list<string>  $examIds
     */
    private function scopedTo(Builder $query, array $examIds): void
    {
        $keys = array_map(fn (string $id): string => AuditLog::key('examinations', $id), $examIds);
        $query->whereIn('subject_key', $keys);
        $query->orWhereIn('attempt_id', ExaminationAttempt::query()->whereIn('exam_id', $examIds)->select('id'));
    }

    private function examId(AuditLog $log): ?string
    {
        if ($log->attempt?->exam_id) {
            return $log->attempt->exam_id;
        }

        return str_starts_with($log->subject_key, AuditLog::key('examinations', ''))
            ? Str::after($log->subject_key, 'examinations:')
            : null;
    }

    /** The desk's own words for a stored outcome, so a reworded sentence never moves the ledger. */
    private function label(string $action): string
    {
        return IntegrityEvent::tryFrom($action)?->label() ?? 'Integrity event';
    }

    /** How loudly the desk shows an event: an offence against the rules, its resolution, or a note of record. */
    private function level(string $action): string
    {
        return match (IntegrityEvent::tryFrom($action)) {
            IntegrityEvent::Reviewed => 'ok',
            IntegrityEvent::PageHidden,
            IntegrityEvent::FullscreenExit,
            IntegrityEvent::CopyAttempt,
            IntegrityEvent::PrintAttempt,
            IntegrityEvent::DevToolsOpen,
            IntegrityEvent::AutoSubmitted => 'warn',
            default => 'info',
        };
    }
}
