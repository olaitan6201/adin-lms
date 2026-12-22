<?php

namespace App\Services\Portal;

/**
 * The identity an institutional account proves for a learner, handed to the person who binds it.
 *
 * The link view is the portal's own record of a directory account: which address the learner signs in with,
 * whether that account is enabled, and when the identity behind it was last verified. `students.user_id` is the
 * register it points at, and this pass never writes it. An account belongs to the platform that admits people,
 * the operations rule for identity mappings bars reading a match off an e-mail address, and a link written on a
 * feed's word is a link nobody is answerable for.
 *
 * What the pass does instead is name the link a person can act on, in the shape `roster:link` asks for, so the
 * feed's evidence arrives at the desk rather than being quietly dropped for want of a column to sit in. A row
 * whose account is disabled or was never verified is reported as proof of nothing, and a learner the people
 * pass has not placed is reported by the reference that failed.
 */
final class PortalAccountWriter
{
    /** The directory state that says a person can sign in with this account today. */
    private const string ENABLED = 'enabled';

    public function write(PortalHydrationRun $run, PortalViewFeed $feed): void
    {
        $feed->walk($run, 'student_account_links', function (PortalHydrationRun $run, PortalRow $row) use ($feed): void {
            $this->report($run, $feed, $row);
        });
    }

    private function report(PortalHydrationRun $run, PortalViewFeed $feed, PortalRow $row): void
    {
        $student = $feed->refer($run, $row, 'students', [
            'external_student_id' => $row->required('student_code'),
        ]);
        if ($student === null) {
            return;
        }

        $account = $row->optional('directory_account');
        if ($account === null) {
            $run->refuse($row->label().': the portal names no directory account, so there is no identity to verify.');

            return;
        }

        $this->verified($run, $row, $account);
    }

    /**
     * The state of the account beside the command that binds it. An enabled account with a verification time is
     * as far as a feed can speak: the person deciding the match is the actor the audit trail records.
     */
    private function verified(PortalHydrationRun $run, PortalRow $row, string $account): void
    {
        $state = $row->optional('authentication_status');
        $verified = $row->moment('last_verified_at');
        if ($state !== self::ENABLED) {
            $run->refuse($row->label().': the portal says '.$account.' is '.($state ?: 'unpublished')
                .', so the learner is left unbound.');

            return;
        }

        if ($verified === null) {
            $run->refuse($row->label().': the portal says '.$account.' is enabled but never verified'
                .', so there is no identity for a person to confirm.');

            return;
        }

        $run->refuse($row->label().': the portal verifies '.$account.' at '.$verified
            .'. Bind it with roster:link '.$row->required('student_code').' <account id> once a person confirms the match.');
    }
}
