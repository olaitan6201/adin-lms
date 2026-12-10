<?php

namespace App\Services\Portal;

/**
 * The portal feed moved into the LMS registers, in the order the registers depend on each other.
 *
 * Structure before programmes, programmes before anything that names a programme: each writer resolves its
 * references against records the feed has already placed, so an order chosen for convenience would report
 * every dependent row as unresolvable. The writers declare the tables they own and seal each one into the
 * audit trail themselves, which keeps a target and the rule that writes it in the same file.
 *
 * The academic catalogue arrived with the curriculum that reads it, because a course the feed cannot place has
 * nowhere to be required from. The delivery chain and the people registers join this sequence as they land.
 */
final class PortalHydration
{
    public function __construct(
        private readonly PortalReader $reader,
        private readonly PortalStructureWriter $structure,
        private readonly PortalProgrammeWriter $programmes,
        private readonly PortalCatalogueWriter $catalogue,
        private readonly PortalCurriculumWriter $curriculum,
    ) {}

    /**
     * @param  bool  $writes  false previews the same counters without writing a row
     */
    public function run(bool $writes = true, ?string $actorId = null): PortalHydrationLedger
    {
        $this->reader->assertAvailable();

        $feed = new PortalViewFeed($this->reader);
        $run = new PortalHydrationRun($writes, $actorId);
        $this->structure->write($run, $feed);
        $pathways = $this->programmes->write($run, $feed);
        $this->catalogue->write($run, $feed);
        $this->curriculum->write($run, $feed, $pathways);

        return $run->ledger();
    }
}
