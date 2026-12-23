<?php

namespace App\Services\Portal;

use App\Enums\EnrolmentStatus;
use App\Services\Roster\ImportRosterFile;
use DomainException;
use Illuminate\Support\Facades\DB;
use stdClass;

/**
 * The registrations: which learner is in which offering, applied by the importer that already owns the rule.
 *
 * A CSV a registrar uploads and the portal's own enrolment view describe the same record, so both arrive at
 * {@see ImportRosterFile::applyEntry()} rather than keeping a second copy of the replay rule here. That rule is
 * what makes a replay of the same extract change nothing, and what makes a withdrawal a status change on a row
 * that survives — access revoked without deleting academic history. The learner and the offering are resolved
 * through the feed first, because the importer creates a stub for anything it cannot find, and a feed that
 * invents an offering would report a load it never earned.
 *
 * A place is taken on the strength of the registration the enrolment names, and {@see PortalEnrolmentProof} weighs
 * that claim once the pair resolves and before the importer is reached: a row naming a class the registers do not
 * hold is reported for the record it lacks, and one naming a class this pass never read is reported for the session
 * nobody weighed, whether the operator capped the load or the publisher stopped exporting the class. A row that
 * enrols a learner into another year's class, or under someone else's number, is academic history nothing upstream
 * stands behind, and these registers hold a place because a record says why rather than because a view listed a pair
 * of codes.
 *
 * The dates the view publishes are not copied: the importer dates a registration from the moment it was
 * applied, and the interval record follows it.
 */
final class PortalRosterWriter
{
    public function __construct(
        private readonly ImportRosterFile $roster,
        private readonly PortalEnrolmentProof $proof,
    ) {}

    /**
     * @param  array<string, string|null>  $delivered  the portal's offering codes mapped to the sessions they run in
     */
    public function write(PortalHydrationRun $run, PortalViewFeed $feed, array $delivered): void
    {
        $feed->walk($run, 'enrolments', function (PortalHydrationRun $run, PortalRow $row) use ($feed, $delivered): void {
            $this->registration($run, $feed, $row, $delivered);
        });

        $run->record('enrolments');
    }

    /**
     * @param  array<string, string|null>  $delivered
     */
    private function registration(PortalHydrationRun $run, PortalViewFeed $feed, PortalRow $row, array $delivered): void
    {
        $status = EnrolmentStatus::tryFrom($row->required('status'));
        if ($status === null) {
            $run->refuse($row->label().': the portal registers it as '.$row->required('status').', which is not a status these registers hold.');

            return;
        }

        $student = $row->required('student_code');
        $offering = $row->required('offering_code');
        $studentId = $feed->refer($run, $row, 'students', ['external_student_id' => $student]);
        $offeringId = $feed->refer($run, $row, 'offerings', ['external_offering_id' => $offering]);
        if ($studentId === null || $offeringId === null) {
            return;
        }

        $gap = $this->proof->refusal($row, $delivered);
        if ($gap !== null) {
            $run->refuse($gap);

            return;
        }

        $held = $this->held($studentId, $offeringId);
        if (! $run->ledger()->writing()) {
            $run->ledger()->count('enrolments', $this->preview($held, $row));

            return;
        }

        if ($this->apply($run, $row, $student, $offering, $status, $held !== null)) {
            $run->journal()->attest($row->view, 'enrolments', ['student_id' => $studentId, 'offering_id' => $offeringId]);
        }
    }

    /**
     * A preview reports what the load would do without calling the importer, since the importer writes as it
     * decides. It compares the stored revision the same way and cannot show one case: a row that contradicts
     * what is stored at the very same revision, which the importer raises as it applies it.
     *
     * @return 'created'|'skipped'|'updated'
     */
    private function preview(?stdClass $held, PortalRow $row): string
    {
        if ($held === null) {
            return 'created';
        }

        return (int) $held->source_revision < $row->revision() ? 'updated' : 'skipped';
    }

    /**
     * Whether the importer took the entry. A registration the registers already hold stands whether or not this
     * row was applied to it, so the receipt may only be named on an accepted row: attesting a refusal would name the
     * load that stopped as the one the enrolment came from.
     */
    private function apply(PortalHydrationRun $run, PortalRow $row, string $student, string $offering, EnrolmentStatus $status, bool $held): bool
    {
        try {
            $changed = $this->roster->applyEntry($student, $offering, $status, $row->revision(), $row->label().' in '.$offering);
        } catch (DomainException $contradiction) {
            $run->refuse($contradiction->getMessage());

            return false;
        }

        $outcome = $changed ? ($held ? 'updated' : 'created') : 'skipped';
        $run->ledger()->count('enrolments', $outcome);

        return true;
    }

    /**
     * The registration the registers already hold for this learner and offering, if any. A preview carries
     * ids for records it never wrote, and no register can hold a row beneath a placeholder, so the lookup is
     * read as nothing rather than sent to a uuid column that would reject the parameter.
     */
    private function held(string $student, string $offering): ?stdClass
    {
        if (PortalHydrationValues::pending($student) || PortalHydrationValues::pending($offering)) {
            return null;
        }

        $stored = DB::table('enrolments')
            ->where(['student_id' => $student, 'offering_id' => $offering])
            ->first();

        return $stored === null ? null : (object) $stored;
    }
}
