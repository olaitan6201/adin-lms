<?php

namespace App\Services\Portal;

use App\Models\PortalFeedRecord;

/**
 * The register row a finished load placed for one portal record, read back on the portal's own code.
 *
 * A hydration run answers this from memory; after the run is gone the receipt it sealed is the only answer, and it
 * is the honest one: some records are keyed in these registers on a value the portal publishes beside the code —
 * a session is held under the label the institution spells its year with, a pathway under the track and programme
 * it is a specialization of — so a reader that re-derives the key would be guessing at the placement the load made
 * rather than reading it. A record the load reported instead of writing has no line here, and a line whose target
 * the writer left empty names a row the feed never landed; both answer as nothing, which is what makes the caller
 * report the gap rather than place a record it cannot name.
 */
final class PortalPlacedTargets
{
    /**
     * @param  array<string, string>  $key  the view's complete identifier, as the contract publishes it
     */
    public function target(string $view, array $key): ?string
    {
        return PortalFeedRecord::query()
            ->where('view', $view)
            ->where('key_digest', PortalRow::keyDigestOf($view, $key))
            ->whereNotNull('target_id')
            ->value('target_id');
    }
}
