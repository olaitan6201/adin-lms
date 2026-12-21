<?php

namespace App\Services\Portal;

use App\Models\PortalFeedRecord;

/**
 * Where a source row stands against the register it would be written into, in the words a receipt uses.
 *
 * Two things stop a walk from writing, and both belong beside each other because a writer decides the same way
 * whichever it meets. A record the institution has retired is news about a departure these registers cannot hold:
 * a faculty is active or it is not, so there is no withdrawn faculty to file. A row the feed has already accepted
 * at a later revision is older news, and one that contradicts the accepted row at the very same revision is a
 * publisher the LMS cannot order — the view carries no second counter that says which of the two payloads the
 * institution means. Both are reported, neither is guessed at, and the register keeps what it holds.
 */
final class PortalRowStanding
{
    /**
     * The values each view uses for a record's own condition rather than for its retirement.
     *
     * The delivery chain does not read a status as a departure: an offering is `scheduled` then `running`, a
     * learner holds a status of their own, and a registration is `withdrawn` while the record of it stays. Those
     * are states a writer maps into a live row, and a status outside the list is treated as retirement rather
     * than written into a column the target reads as an enum.
     */
    private const CONDITIONS = [
        'enrolments' => ['registered', 'withdrawn'],
        'offerings' => ['scheduled', 'running'],
        'students' => ['active', 'provisional', 'on_leave', 'deferred', 'suspended', 'withdrawn', 'graduated'],
    ];

    /**
     * Why this row does not reach a writer, or null when the walk may place it.
     */
    public static function refusal(PortalRow $row): ?string
    {
        return self::retirement($row) ?? self::outranked($row, self::accepted($row));
    }

    /**
     * The row the feed accepted for this source key at the load that last reached it. The stored receipt is the
     * only ordering these registers have — a course row does not say which portal revision it came from — so it
     * is read from the table rather than from anything this walk buffered, which is what lets a preview report the
     * rows a real load would decline.
     */
    private static function accepted(PortalRow $row): ?PortalFeedRecord
    {
        return PortalFeedRecord::query()
            ->where('view', $row->view)
            ->where('key_digest', $row->keyDigest())
            ->first();
    }

    /**
     * The status that tells the feed this record has left the institution's registers rather than changed shape
     * inside one. A view that uses status for the record's own condition hands every row to its writer instead.
     */
    private static function retirement(PortalRow $row): ?string
    {
        if (! PortalViewContract::publishes($row->view, 'status')) {
            return null;
        }

        $status = $row->optional('status');
        if ($status === null || $status === 'active') {
            return null;
        }

        if (in_array($status, self::CONDITIONS[$row->view] ?? [], true)) {
            return null;
        }

        return $row->label().': the portal marks it '.$status.', which these registers cannot hold.';
    }

    /**
     * What the receipt says about a row this load wants to write. A revision behind the accepted one is stale
     * news, and a revision level with a payload the feed never took is a contradiction for a person to reconcile;
     * in both cases the load that reached the register first is the one the institution is entitled to keep.
     */
    private static function outranked(PortalRow $row, ?PortalFeedRecord $held): ?string
    {
        if ($held === null) {
            return null;
        }

        $revision = $row->revision();
        if ($held->source_revision > $revision) {
            return $row->label().': the feed accepted revision '.$held->source_revision.' and this load carries '.$revision.', so the register stands.';
        }

        if ($held->source_revision === $revision && $held->payload_digest !== $row->digest()) {
            return $row->label().': revision '.$revision.' carries a payload the feed did not accept, which this load leaves for reconciliation.';
        }

        return null;
    }
}
