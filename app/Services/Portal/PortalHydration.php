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
 * nowhere to be required from. The delivery chain follows the calendar and the plan it is drawn from, the
 * people registers follow the programmes a learner is admitted to, the staff register follows the departments
 * that employ it, and the enrolments come last because an importer that finds neither side would have to invent
 * one.
 */
final class PortalHydration
{
    public function __construct(
        private readonly PortalReader $reader,
        private readonly PortalStructureWriter $structure,
        private readonly PortalProgrammeWriter $programmes,
        private readonly PortalCatalogueWriter $catalogue,
        private readonly PortalCurriculumWriter $curriculum,
        private readonly PortalOfferingWriter $offerings,
        private readonly PortalPeopleWriter $people,
        private readonly PortalStaffWriter $staff,
        private readonly PortalRosterWriter $roster,
    ) {}

    /**
     * @param  bool  $writes  false previews the same counters without writing a row
     * @param  bool  $withLecturers  let the feed correct the department of staff it cannot register
     */
    public function run(bool $writes = true, ?string $actorId = null, bool $withLecturers = false): PortalHydrationLedger
    {
        $this->reader->assertAvailable();

        $feed = new PortalViewFeed($this->reader);
        $run = new PortalHydrationRun($writes, $actorId);
        $calendar = $this->structure->write($run, $feed);
        $pathways = $this->programmes->write($run, $feed);
        $this->catalogue->write($run, $feed);
        $this->curriculum->write($run, $feed, $pathways);
        $this->offerings->write($run, $feed, $calendar['terms']);
        $this->people->write($run, $feed, $calendar['sessions']);
        $this->staff->write($run, $feed, $withLecturers);
        $this->roster->write($run, $feed);

        return $run->ledger();
    }
}
