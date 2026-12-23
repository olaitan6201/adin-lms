<?php

namespace App\Services\Portal;

use App\Models\PortalFeedRecord;
use Illuminate\Database\Eloquent\Builder;

/**
 * The records the portal used to export and has stopped naming, read from the receipts a walk left.
 *
 * An institution retires a faculty, closes a cohort or withdraws a lecturer, and the published view simply carries
 * one row fewer: nothing arrives to say the record is gone. The registers still hold it, so the feed has to answer
 * the absence itself — and it is the only place the question can be asked, because a course row does not record that
 * a view stopped publishing it.
 *
 * The answer is exact because each receipt line names the walk that last read its row, whether that walk took the
 * row, reported it or declined it. Absence is therefore read as absence: a line this run noted was exported, and a
 * view that lost one record while gaining another still names the record it lost instead of tying even on a count.
 *
 * Nothing here removes anything, and nothing here says the record should be. A retired portal row leaves the LMS
 * record, its enrolments and its history standing until a person decides otherwise; the most this can do is tell the
 * desk which names stopped arriving.
 */
final class PortalQuietRecords
{
    /** How many records are named for the operator before the run only counts how many more there are. */
    private const int NAMES = 5;

    /**
     * Why this run's snapshot came up short of what the registers hold, which is nothing when it came up even.
     *
     * A run that never opened has noted no reads, so it is told nothing: a preview writes no receipts and cannot be
     * asked to have read a record out of the export.
     *
     * @return list<string>
     */
    public static function since(?string $runId, string $view): array
    {
        if ($runId === null) {
            return [];
        }

        $quiet = self::unread($runId, $view);
        if ($quiet['total'] === 0) {
            return [];
        }

        return self::reasons($view, $quiet['keys'], $quiet['total']);
    }

    /**
     * How many records this view holds that the walk did not note, and the first few of their keys.
     *
     * Both reads ride the unique (view, key_digest) the receipts keep themselves by. The digests order the named
     * records, so the same shortfall names the same ones on a replay.
     *
     * @return array{total: int, keys: list<array<string, mixed>>}
     */
    private static function unread(string $runId, string $view): array
    {
        $lines = PortalFeedRecord::query()->where('view', $view)->whereNotNull('target_table')
            ->where(function (Builder $line) use ($runId): void {
                $line->whereNull('last_read_run_id')->orWhere('last_read_run_id', '!=', $runId);
            });

        $total = (clone $lines)->count();
        $keys = $lines->orderBy('key_digest')->limit(self::NAMES)->pluck('key_data')->all();

        return ['total' => $total, 'keys' => $keys];
    }

    /**
     * One line per record named, and one more for the rest when the cap left records unnamed.
     *
     * @param  list<array<string, mixed>>  $keys
     * @return list<string>
     */
    private static function reasons(string $view, array $keys, int $total): array
    {
        $reasons = [];
        foreach ($keys as $key) {
            $reasons[] = "{$view} ".PortalHydrationValues::key($key).': the registers hold this record and this snapshot no longer exports it; nothing was removed.';
        }

        if ($total <= self::NAMES) {
            return $reasons;
        }

        $rest = $total - self::NAMES;
        $plural = $rest === 1 ? 'record' : 'records';

        return [...$reasons, "{$view}: {$rest} more {$plural} the feed placed stopped being exported; nothing was removed."];
    }
}
