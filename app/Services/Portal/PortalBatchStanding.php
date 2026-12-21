<?php

namespace App\Services\Portal;

/**
 * What a hydration run had worked out when a batch began, kept so a retried batch starts from it again.
 *
 * The database answers a deadlock by rolling the transaction back and running the same closure a second time.
 * Its rollback reaches the register rows and the receipt lines that attempt wrote; it reaches nothing it resolved
 * in PHP, which would otherwise hand the retry an identifier for a record its own rollback deleted and counters
 * that grew on both attempts. Each holder keeps the shape of its own state: this carries the two slices without
 * either of them having to describe the other.
 */
final class PortalBatchStanding
{
    /**
     * @param  array<string, mixed>  $records  what {@see PortalPlacedRecords} had resolved, slot by slot
     * @param  array<string, mixed>  $counters  what {@see PortalHydrationLedger} had counted and reported
     */
    public function __construct(
        public readonly array $records,
        public readonly array $counters,
    ) {}
}
