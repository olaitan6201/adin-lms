<?php

namespace App\Services\Insights;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * The audit trail an institution lead is asked for first: the six most recent
 * recorded events. Entries written with an explicit message keep their wording;
 * otherwise the action code is shown as a readable label.
 */
final class AdminOverviewActivity
{
    public function recent(): array
    {
        return DB::table('audit_logs as a')
            ->leftJoin('users as u', 'u.id', '=', 'a.actor_id')
            ->where('a.occurred_at', '>=', now('UTC')->subDay())
            ->orderByDesc('a.occurred_at')
            ->orderBy('a.id')
            ->limit(6)
            ->get(['a.id', 'a.action', 'a.details', 'a.occurred_at', 'u.full_name'])
            ->map(fn (object $row): array => [
                'id' => $row->id,
                'who' => $row->full_name ?? 'System',
                'action' => $this->message($row->details) ?? Str::headline(str_replace(['.', '_'], ' ', $row->action)),
                'when' => Carbon::parse($row->occurred_at, 'UTC')->diffForHumans(['parts' => 1]),
            ])
            ->all();
    }

    private function message(?string $details): ?string
    {
        $decoded = $details === null ? null : json_decode($details, true);

        return is_array($decoded) && is_string($decoded['message'] ?? null) ? $decoded['message'] : null;
    }
}
