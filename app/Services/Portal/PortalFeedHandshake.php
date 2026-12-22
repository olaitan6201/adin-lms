<?php

namespace App\Services\Portal;

use App\Enums\PortalFeedOutcome;
use App\Models\PortalFeedRun;
use Carbon\CarbonImmutable;

/**
 * What this installation knows about the portal feed without dialling it.
 *
 * The integrations desk answers "is the feed working?" on every load, and the only honest answer comes from the
 * receipts a write run filed — never from opening the portal, which would put a source scan behind an admin page
 * and report a feed as healthy because a query happened to answer. So the handshake reads `portal_feed_runs`,
 * which is bounded by the views the contract publishes, and keeps three states apart that a single word used to
 * run together: the connection is configured in this environment, a walk was read at a recorded time, and a walk
 * finished. A configured feed nobody has run is the first state alone.
 *
 * The newest run per view is what stands, because a replay that changed nothing still files a sealed run: a load
 * that moved no column is a feed that was read and found current, which is not the same as silence. A view whose
 * last walk is still open, sealed short, or never filed at all is named rather than averaged into a count.
 *
 * These are operational states, not a verdict on whether the registers are correct — only the load and the audit
 * trail beside it say what a value became.
 */
final class PortalFeedHandshake
{
    public function __construct(private readonly PortalReader $reader) {}

    /**
     * The feed as the receipts describe it, with the views the pipeline reads named against what has been walked.
     *
     * @return array{
     *     configured: bool,
     *     reason: string,
     *     checked_at: CarbonImmutable|null,
     *     complete_at: CarbonImmutable|null,
     *     generation: int|null,
     *     stalled: list<string>,
     *     short: list<string>,
     *     unread: list<string>,
     *     refused: int,
     *     publisher_gap: bool
     * }
     */
    public function report(): array
    {
        $configured = $this->reader->available();
        $standing = $this->standing();

        return [
            'configured' => $configured,
            'reason' => $configured ? '' : $this->reader->reasonUnavailable(),
            'checked_at' => $standing['checked_at'],
            'complete_at' => $this->lastComplete(),
            'generation' => $standing['generation'],
            'stalled' => $standing['stalled'],
            'short' => $standing['short'],
            'unread' => $this->unread($standing['read']),
            'refused' => $standing['refused'],
            'publisher_gap' => $standing['publisher_gap'],
        ];
    }

    /**
     * The state each walked view is in, read once per view rather than once per load.
     *
     * @return array{checked_at: CarbonImmutable|null, generation: int|null, stalled: list<string>, short: list<string>,
     *     refused: int, publisher_gap: bool, read: list<string>}
     */
    private function standing(): array
    {
        $standing = ['checked_at' => null, 'generation' => null, 'stalled' => [], 'short' => [], 'refused' => 0, 'publisher_gap' => false, 'read' => []];

        foreach ($this->walks() as $run) {
            $standing['read'][] = $run->view;
            $standing['checked_at'] = $this->later($standing['checked_at'], $run->started_at);
            $standing['refused'] += $run->rows_refused;
            $standing['publisher_gap'] = $standing['publisher_gap'] || $run->rows_orderable < $run->rows_published;

            if ($run->publisher_revision !== null && $run->publisher_revision > ($standing['generation'] ?? 0)) {
                $standing['generation'] = $run->publisher_revision;
            }

            if ($run->outcome === PortalFeedOutcome::Running) {
                $standing['stalled'][] = $run->view;
            } elseif ($run->outcome !== PortalFeedOutcome::Completed) {
                $standing['short'][] = $run->view.' ('.$run->outcome->value.')';
            }
        }

        return $standing;
    }

    /**
     * One run per view: the latest the receipts hold. A view whose newest two runs were filed in the same second
     * is settled by their identifiers, which the receipts carry in time order and nothing finer — without that,
     * the engine returns the tied rows in whichever order it reaches them and the same receipts answer differently
     * on two loads of the same page.
     *
     * @return list<PortalFeedRun>
     */
    private function walks(): array
    {
        $newest = PortalFeedRun::query()->selectRaw('view, max(started_at) as started_at')->groupBy('view');

        return PortalFeedRun::query()
            ->joinSub($newest, 'latest', function ($join): void {
                $join->on('latest.view', '=', 'portal_feed_runs.view')
                    ->on('latest.started_at', '=', 'portal_feed_runs.started_at');
            })
            ->orderBy('portal_feed_runs.view')
            ->orderByDesc('portal_feed_runs.id')
            ->get()
            ->unique('view')
            ->values()
            ->all();
    }

    /** The most recent walk that finished, which is the last time a view was carried to the end of its snapshot. */
    private function lastComplete(): ?CarbonImmutable
    {
        $finished = PortalFeedRun::query()
            ->where('outcome', PortalFeedOutcome::Completed)
            ->latest('sealed_at')
            ->first();

        return $finished?->sealed_at;
    }

    /**
     * The views the pipeline reads that no run has ever filed. A feed that was only half walked reads as current
     * otherwise, because the views it never reached are absent from every count the receipts hold.
     *
     * @param  list<string>  $read
     * @return list<string>
     */
    private function unread(array $read): array
    {
        return array_values(array_diff(array_merge(...array_values(PortalHydration::PASSES)), $read));
    }

    private function later(?CarbonImmutable $held, ?CarbonImmutable $candidate): ?CarbonImmutable
    {
        return $candidate !== null && ($held === null || $candidate->greaterThan($held)) ? $candidate : $held;
    }
}
