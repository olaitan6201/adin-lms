<?php

namespace App\Services\Portal;

use App\Enums\PortalFeedAuditAction;
use App\Enums\PortalFeedOutcome;
use App\Models\AuditLog;

/**
 * What a hydration run did, and what it leaves in the audit trail.
 *
 * Counters are kept per target table rather than globally, because a receipt that says "40 records" hides
 * whether those were 40 new offerings or 40 renamed faculties. The trail follows the same shape the
 * registrar feed already uses: one entry per table per run under a shared feed key, plus an entry on the
 * record itself only when the feed moved a value a record already held. A replay that changed nothing
 * writes nothing at all — silence is the steady state, and an audit row per no-op would make the trail
 * unreadable inside a week.
 *
 * A dry run counts exactly as a real one does and writes no row, so the preview and the load agree.
 */
final class PortalHydrationLedger
{
    /** The trail key the inbound feeds already share, so one ledger line names one reconciliation. */
    public const string SUBJECT = 'feed:portal';

    /**
     * @var array<string, array{created: int, updated: int, skipped: int}>
     */
    private array $tables = [];

    /**
     * @var list<string>
     */
    private array $exceptions = [];

    /**
     * How far each view this run walked got, in the order the passes reached them.
     *
     * @var array<string, PortalFeedOutcome>
     */
    private array $outcomes = [];

    public function __construct(
        private readonly bool $writes,
        private readonly ?string $actorId = null,
    ) {}

    /**
     * The outcome a walk sealed for one view. A receipt that only counts rows cannot tell a register that was
     * already current from a read that stopped short of the rows the portal holds, which is the difference between
     * a quiet feed and a population nobody finished.
     */
    public function outcome(string $view, PortalFeedOutcome $outcome): void
    {
        $this->outcomes[$view] = $outcome;
    }

    /**
     * @return array<string, PortalFeedOutcome>
     */
    public function outcomes(): array
    {
        return $this->outcomes;
    }

    /**
     * @param  'created'|'updated'|'skipped'  $outcome
     */
    public function count(string $table, string $outcome): void
    {
        $this->tables[$table] ??= ['created' => 0, 'updated' => 0, 'skipped' => 0];
        $this->tables[$table][$outcome]++;
    }

    /**
     * A row the feed read and will not write. Named rather than dropped, because a feed that quietly skips
     * is indistinguishable from a feed that was never given the row.
     */
    public function refuse(string $reason): void
    {
        $this->exceptions[] = $reason;
    }

    /**
     * The run-level entry for one target table, sealed once that writer has finished with it.
     */
    public function reconcile(string $table): void
    {
        $counts = $this->tables[$table] ?? [];
        if (! $this->writes || ($counts['created'] ?? 0) + ($counts['updated'] ?? 0) === 0) {
            return;
        }

        AuditLog::forceCreate([
            'actor_id' => $this->actorId,
            'subject_key' => self::SUBJECT,
            'action' => PortalFeedAuditAction::Reconciled->value,
            'occurred_at' => now(),
            'details' => ['table' => $table] + $counts,
        ]);
    }

    /**
     * @param  array<string, mixed>  $changed
     */
    public function correct(string $view, string $table, string $id, array $changed): void
    {
        if (! $this->writes) {
            return;
        }

        AuditLog::forceCreate([
            'actor_id' => $this->actorId,
            'subject_key' => AuditLog::key($table, $id),
            'action' => PortalFeedAuditAction::Corrected->value,
            'occurred_at' => now(),
            'details' => ['view' => $view, 'attributes' => $changed],
        ]);
    }

    /**
     * Whether the run this ledger belongs to writes. A writer that hands a row to another service rather than
     * placing it here has to hold that service back during a preview, which is the one case this class's own
     * write guard cannot reach.
     */
    public function writing(): bool
    {
        return $this->writes;
    }

    /**
     * @return array<string, array{created: int, updated: int, skipped: int}>
     */
    public function tables(): array
    {
        return $this->tables;
    }

    /**
     * @return list<string>
     */
    public function exceptions(): array
    {
        return $this->exceptions;
    }

    /** How many rows this run has reported rather than written, which is what a receipt counts as refused. */
    public function refusals(): int
    {
        return count($this->exceptions);
    }

    /**
     * What has been counted and reported so far, in the shape only this class reads.
     *
     * @return array{tables: array<string, array{created: int, updated: int, skipped: int}>, exceptions: list<string>, outcomes: array<string, PortalFeedOutcome>}
     */
    public function standing(): array
    {
        return ['tables' => $this->tables, 'exceptions' => $this->exceptions, 'outcomes' => $this->outcomes];
    }

    /**
     * Stand where the run stood before an attempt the database rolled back, so the retry's counters describe the
     * rows that committed. The audit entries that attempt wrote are gone with its transaction; the names it
     * reported would outlive it in a run that read them as this load's own refusals.
     *
     * @param  array{tables: array<string, array{created: int, updated: int, skipped: int}>, exceptions: list<string>, outcomes: array<string, PortalFeedOutcome>}  $standing
     */
    public function return_to(array $standing): void
    {
        $this->tables = $standing['tables'];
        $this->exceptions = $standing['exceptions'];
        $this->outcomes = $standing['outcomes'];
    }

    /**
     * @return array{created: int, updated: int, skipped: int, refused: int}
     */
    public function totals(): array
    {
        $totals = ['created' => 0, 'updated' => 0, 'skipped' => 0];
        foreach ($this->tables as $counts) {
            foreach ($totals as $outcome => $count) {
                $totals[$outcome] += $counts[$outcome];
            }
        }

        return $totals + ['refused' => count($this->exceptions)];
    }
}
