<?php

namespace App\Services\Portal;

use DomainException;

/**
 * The portal feed moved into the LMS registers, in the order the registers depend on each other.
 *
 * Structure before programmes, programmes before anything that names a programme: each writer resolves its
 * references against records the feed has already placed, so an order chosen for convenience would report
 * every dependent row as unresolvable. The writers declare the tables they own and seal each one into the
 * audit trail themselves, which keeps a target and the rule that writes it in the same file.
 *
 * The academic catalogue arrived with the curriculum that reads it, because a course the feed cannot place has
 * nowhere to be required from. The delivery chain follows the calendar and the plan it is drawn from: an
 * equivalence is drawn against a plan, and a picture is hung on the learner whose record names its file key. The
 * people registers follow the programmes a learner is admitted to, the staff register follows the departments that
 * employ it, the reconciliations of authority and of sign-in follow the people they name, and the enrolments come
 * last because an importer that finds neither side would have to invent one. The delivery pass carries the session
 * each class runs in down to the enrolments, which are proved by the registration they name and a registration holds
 * a learner for one year.
 */
final class PortalHydration
{
    /**
     * The passes in the order their targets depend on each other, each naming the portal views it reads.
     *
     * An operator may stop a load after a view, never start it at one: a pass resolves its references against
     * the records the passes ahead of it placed, so a lone offering or enrolment row would report everything it
     * needs as news the feed has not brought yet.
     *
     * @var array<string, list<string>>
     */
    public const PASSES = [
        'structure' => ['faculties', 'departments', 'academic_sessions', 'terms', 'cohorts'],
        'programmes' => ['programmes', 'programme_levels', 'programme_pathways'],
        'catalogue' => ['courses'],
        'curriculum' => ['programme_requirements'],
        'offerings' => ['offerings'],
        'equivalences' => ['offering_requirements'],
        'people' => ['students', 'student_registrations'],
        'photographs' => ['institution', 'file_objects'],
        'identity' => ['student_account_links'],
        'staff' => ['staff'],
        'authorities' => ['staff_role_assignments'],
        'roster' => ['enrolments'],
    ];

    /**
     * The published views no pass writes, each with the reason the registers leave it out.
     *
     * A view held back on purpose is named here so a stopped load says who owns the record instead of sounding
     * like an oversight. `applications` is the one: an admission is the platform's act, and these registers
     * begin at the roster it produces, so nothing here may pre-empt a decision the platform has not made.
     *
     * @var array<string, string>
     */
    public const KEPT_OUT = [
        'applications' => 'admission is the platform\'s act and these registers start at the roster it produces',
    ];

    public function __construct(
        private readonly PortalReader $reader,
        private readonly PortalStructureWriter $structure,
        private readonly PortalProgrammeWriter $programmes,
        private readonly PortalCatalogueWriter $catalogue,
        private readonly PortalCurriculumWriter $curriculum,
        private readonly PortalOfferingWriter $offerings,
        private readonly PortalEquivalenceWriter $equivalences,
        private readonly PortalPeopleWriter $people,
        private readonly PortalPhotographWriter $photographs,
        private readonly PortalAccountWriter $identity,
        private readonly PortalStaffWriter $staff,
        private readonly PortalAuthorityWriter $authorities,
        private readonly PortalRosterWriter $roster,
    ) {}

    /**
     * @param  bool  $writes  false previews the same counters without writing a row
     * @param  string|null  $actorId  the officer who started the load, when a person started it
     * @param  bool  $withLecturers  report the department the roster infers for staff the feed cannot register
     * @param  string|null  $through  stop after the pass that publishes this view, keeping the passes it needs
     * @param  int|null  $limit  read at most this many rows from each view, which makes the load partial
     */
    public function run(
        bool $writes = true,
        ?string $actorId = null,
        bool $withLecturers = false,
        ?string $through = null,
        ?int $limit = null,
    ): PortalHydrationLedger {
        $this->reader->assertAvailable();

        $feed = new PortalViewFeed($this->reader, $limit);
        $run = new PortalHydrationRun($writes, $actorId);
        $pass = $through === null ? null : self::pass($through);

        $calendar = $this->structure->write($run, $feed);
        if ($pass === 'structure') {
            return $run->ledger();
        }

        $pathways = $this->programmes->write($run, $feed);
        if ($pass === 'programmes') {
            return $run->ledger();
        }

        $this->catalogue->write($run, $feed);
        if ($pass === 'catalogue') {
            return $run->ledger();
        }

        $this->curriculum->write($run, $feed, $pathways);
        if ($pass === 'curriculum') {
            return $run->ledger();
        }

        $delivered = $this->offerings->write($run, $feed, $calendar['terms']);
        if ($pass === 'offerings') {
            return $run->ledger();
        }

        $this->equivalences->write($run, $feed);
        if ($pass === 'equivalences') {
            return $run->ledger();
        }

        $photographs = $this->people->write($run, $feed, $calendar['sessions']);
        if ($pass === 'people') {
            return $run->ledger();
        }

        $this->photographs->write($run, $feed, $photographs);
        if ($pass === 'photographs') {
            return $run->ledger();
        }

        $this->identity->write($run, $feed);
        if ($pass === 'identity') {
            return $run->ledger();
        }

        $this->staff->write($run, $feed, $withLecturers);
        if ($pass === 'staff') {
            return $run->ledger();
        }

        $this->authorities->write($run, $feed);
        if ($pass === 'authorities') {
            return $run->ledger();
        }

        $this->roster->write($run, $feed, $delivered);

        return $run->ledger();
    }

    /**
     * The pass a published view belongs to, so a load can be stopped there. A view these registers do not
     * hydrate is refused by name rather than passed over, because the operator asked for a record the feed
     * deliberately leaves out of the registers.
     */
    public static function pass(string $view): string
    {
        foreach (self::PASSES as $pass => $views) {
            if (in_array($view, $views, true)) {
                return $pass;
            }
        }

        $reason = self::KEPT_OUT[$view] ?? (in_array($view, PortalViewContract::views(), true)
            ? 'no pass reads it'
            : 'the portal publishes no view of that name');

        throw new DomainException('The academic portal feed does not hydrate '.$view.', because '.$reason.'.');
    }

    /**
     * Every view a load can be stopped after, for the message that names the choices.
     *
     * @return list<string>
     */
    public static function views(): array
    {
        return array_merge(...array_values(self::PASSES));
    }
}
