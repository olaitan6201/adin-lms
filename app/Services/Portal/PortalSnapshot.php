<?php

namespace App\Services\Portal;

/**
 * What one published view held at a moment of the walk, written down twice to seal the snapshot it read under.
 *
 * The two counts answer different questions. `published` is the whole view as the portal has it; `orderable`
 * is the part of it a paged walk can resume from, which differs when a row carries no value in one of its
 * identifying columns or none in the replay counter the pages are resumed from. Saying the difference out loud is
 * what keeps a short load from reading as a complete register. `revision` is the highest replay counter in the
 * view, the closest thing this feed has to a publisher generation: an in-place edit that leaves it alone is
 * invisible here, and is caught by the per-record digest rather than by this seal.
 */
final class PortalSnapshot
{
    public function __construct(
        public readonly string $view,
        public readonly int $published,
        public readonly int $orderable,
        public readonly int $revision,
    ) {}

    /**
     * What the walk did not carry away from the snapshot it began under, in the words a receipt uses.
     *
     * The seal taken after the read closed is the second argument because a snapshot cannot observe the
     * publisher moving inside itself; only a read outside it can. A view that changed shape mid-walk is
     * reported as a partial load, which is the honest state of a hydration across two servers.
     *
     * @return list<string>
     */
    public function gaps(self $closed, int $seen): array
    {
        $reasons = [];
        if ($this->published !== $this->orderable) {
            $reasons[] = "{$this->view}: the feed holds {$this->published} rows and the walk can resume past {$this->orderable}, because some publish no complete identifier or carry no replay counter.";
        }

        if ($seen !== $this->orderable) {
            $reasons[] = "{$this->view}: the snapshot held {$this->orderable} rows and the walk read {$seen}, so it stopped short of the records it began with.";
        }

        if (! $this->holds($closed)) {
            $reasons[] = "{$this->view}: the publisher moved while the walk read ({$this->published} rows at revision {$this->revision}, {$closed->published} at revision {$closed->revision}), so this load is partial and a replay is needed.";
        }

        return $reasons;
    }

    /** Whether the view stands exactly as the walk found it. */
    private function holds(self $closed): bool
    {
        return $this->published === $closed->published
            && $this->orderable === $closed->orderable
            && $this->revision === $closed->revision;
    }
}
