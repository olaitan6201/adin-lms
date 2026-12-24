<?php

namespace App\Services\Portal;

use App\Enums\PortalFeedOutcome;
use App\Models\PortalFeedRun;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Facades\DB;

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
 * last walk is still open, sealed short, or never filed at all is named rather than averaged into a count - except a
 * view the pipeline reads only on behalf of a record that names one, which is stated as not applicable.
 *
 * These are operational states, not a verdict on whether the registers are correct — only the load and the audit
 * trail beside it say what a value became.
 */
final class PortalFeedHandshake
{
    /**
     * A view some pass reads only on behalf of a record that names one, and the view whose walk supplies it.
     *
     * `file_objects` is the only case: the photographs pass carries a learner's file key to it, so a register nobody
     * has photographed has no reason to open the view. Naming it here lets the desk state that as a decision rather
     * than file an unanswerable warning about a feed nobody walked (audit High 2d). Where references exist and no
     * media host is configured, the run files a refusal naming the view, so it is still carried as a refused row.
     *
     * @var array<string, string> held view => the walked view that would have supplied its references
     */
    private const READ_ON_BEHALF = ['file_objects' => 'students'];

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
     *     not_applicable: list<string>,
     *     refused: int,
     *     publisher_gap: bool
     * }
     */
    public function report(): array
    {
        $configured = $this->reader->available();
        $standing = $this->standing();
        $held = $this->heldBack($standing['read']);

        return [
            'configured' => $configured,
            'reason' => $configured ? '' : $this->reader->reasonUnavailable(),
            'checked_at' => $standing['checked_at'],
            'complete_at' => $this->lastComplete(),
            'generation' => $standing['generation'],
            'stalled' => $standing['stalled'],
            'short' => $standing['short'],
            'unread' => $this->unread($standing['read'], $held),
            'not_applicable' => array_values($held),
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
        $grammar = PortalFeedRun::query()->getQuery()->getGrammar();

        $ranked = DB::table('portal_feed_runs')
            ->select('id')
            ->selectRaw('row_number() over (partition by '.$grammar->wrap('view')
                .' order by '.$grammar->wrap('started_at').' desc, id desc) as newest');

        return PortalFeedRun::query()
            ->whereIn('id', fn (QueryBuilder $crown): mixed => $crown->select('crown.id')
                ->fromSub($ranked, 'crown')
                ->where('crown.newest', 1))
            ->orderBy('portal_feed_runs.view')
            ->get()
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
     * @param  array<string, string>  $held  views no run is owed yet, which are not a feed nobody opened
     * @return list<string>
     */
    private function unread(array $read, array $held): array
    {
        return array_values(array_diff(array_merge(...array_values(PortalHydration::PASSES)), [...$read, ...array_keys($held)]));
    }

    /**
     * The on-behalf views this installation may leave unwalked, which is only the case once the pass that would have
     * supplied their references has itself been read. A load that stopped short of that pass still owes the view, so
     * it stays where it was: unread.
     *
     * @param  list<string>  $read
     * @return array<string, string> held view => why the desk holds it back
     */
    private function heldBack(array $read): array
    {
        $held = [];
        foreach (self::READ_ON_BEHALF as $view => $supplier) {
            if (in_array($view, $read, true) || ! in_array($supplier, $read, true)) {
                continue;
            }

            $held[$view] = $view.' is read on behalf of a '.$supplier.' record naming a portal file, and none named one';
        }

        return $held;
    }

    private function later(?CarbonImmutable $held, ?CarbonImmutable $candidate): ?CarbonImmutable
    {
        return $candidate !== null && ($held === null || $candidate->greaterThan($held)) ? $candidate : $held;
    }
}
