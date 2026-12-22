<?php

namespace App\Services\Portal;

/**
 * Whether the registration an enrolment names proves the place in the class the row takes.
 *
 * `enrolments` is a current-state view: it says a learner sits in a class, and `registration_code` is the upstream
 * record that says why. The LMS keeps that proof as a placement a registrar accepts, which a feed may not mint, so
 * the check is read from the export beside the row, which publishes the registration's own learner and session. A row
 * that answers to nothing, to a standing the portal no longer holds open, to another learner, or to a year the class
 * does not run in is reported rather than enrolled: the register keeps what it holds, and the gap is the portal's to
 * correct.
 *
 * Every part of the weighing is on portal codes, which is what lets a preview report exactly the rows a load refuses.
 * Neither side can be read from these registers: a preview carries placeholder ids for records it never wrote, and an
 * offering an officer typed in by hand has no published registration beside it to compare against.
 */
final class PortalEnrolmentProof
{
    public function __construct(private readonly PortalRegistrationIndex $registrations) {}

    /**
     * Why this enrolment row proves no place, or null when the roster pass may take it.
     *
     * @param  array<string, string|null>  $delivered  the portal's offering codes mapped to the sessions they run in
     */
    public function refusal(PortalRow $row, array $delivered): ?string
    {
        $code = $row->optional('registration_code');
        if ($code === null || $code === '') {
            return $row->label().': the portal publishes no registration behind it, so the place in a class rests on nothing.';
        }

        $held = $this->registrations->registration($code);
        if ($held === null) {
            return $row->label().': '.$this->registrations->reason($code).', so the place it names is not taken.';
        }

        if ($held['student'] !== $row->required('student_code')) {
            return $row->label().': the registration '.$code.' belongs to the learner '.$held['student'].', not the one it enrols, so the place it names is not taken.';
        }

        return $this->session($row, $code, $held['session'], $delivered);
    }

    /**
     * A registration holds a learner for one year, and the classes it proves are the ones run inside it: a place in
     * another year's class is a move a registrar records as a new placement, not news an enrolment row carries. The
     * session a class runs in arrives from the offerings pass, the only place the pair is published together. A class
     * the walk did not reach is left to the reference that resolves it, and one the portal sequenced in no year at all
     * is reported rather than enrolled against whichever registration happens to hold the code.
     *
     * @param  array<string, string|null>  $delivered
     */
    private function session(PortalRow $row, string $code, string $session, array $delivered): ?string
    {
        $offering = $row->required('offering_code');
        if (! array_key_exists($offering, $delivered)) {
            return null;
        }

        $runs = $delivered[$offering];
        if ($runs === null) {
            return $row->label().': the portal sequences '.$offering.' in no session, so the registration '.$code.' cannot be checked against it.';
        }

        if ($runs === $session) {
            return null;
        }

        return $row->label().': the registration '.$code.' registers the learner in session '.$session.', not the '.$runs.' the class runs in, so the place it names is not taken.';
    }
}
