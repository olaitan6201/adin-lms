<?php

namespace App\Services\Portal;

use App\Enums\StudentStatus;

/**
 * The people registers: a learner as the institution holds them, and the session they are registered in.
 *
 * A learner is keyed on the portal's own student code, which is the same column the roster feed keys on, so a
 * profile imported from a file and a profile published by the feed land on one record. `user_id` stays NULL —
 * `roster:link` remains the only thing that binds a learner to a sign-in, and an account belongs to the
 * platform that issues it rather than to an import.
 *
 * The session record comes from `student_registrations` rather than from the learner row, because the learner
 * row carries an entry year and no session: an entry year cannot say which academic session a person is
 * registered in without this application guessing. Programme and level arrive the same way the roster importer
 * resolves them, on the codes the institution publishes.
 *
 * Two values are decisions rather than copies. `StudentStatus` holds three cases against the portal's six, so
 * a learner the portal marks provisional, on leave, deferred or withdrawn is recorded as suspended and reported
 * as a lossy mapping rather than left unread. The portal's personal e-mail, phone, date of birth, gender,
 * nationality, photo and access requirement have no column in these registers, and the feed writes the
 * institutional address only.
 */
final class PortalPeopleWriter
{
    /** The registration status that means the learner holds a place in the session. */
    private const string LIVE = 'registered';

    /**
     * What each published learner state becomes in the three statuses these registers hold.
     *
     * @var array<string, StudentStatus>
     */
    private const STATUSES = [
        'active' => StudentStatus::Active,
        'graduated' => StudentStatus::Graduated,
        'provisional' => StudentStatus::Suspended,
        'on_leave' => StudentStatus::Suspended,
        'deferred' => StudentStatus::Suspended,
        'withdrawn' => StudentStatus::Suspended,
    ];

    /**
     * @param  array<string, string>  $sessions  the portal's session codes mapped to the records placed for them
     */
    public function write(PortalHydrationRun $run, PortalViewFeed $feed, array $sessions): void
    {
        $this->learners($run, $feed);
        $this->registrations($run, $feed, $sessions);

        foreach (['students', 'student_sessions'] as $table) {
            $run->record($table);
        }
    }

    private function learners(PortalHydrationRun $run, PortalViewFeed $feed): void
    {
        $feed->walk($run, 'students', function (PortalHydrationRun $run, PortalRow $row): void {
            $key = ['external_student_id' => $row->required('student_code')];
            $run->place($row->view, 'students', $key, $this->profile($run, $row));
        });
    }

    /**
     * The columns these registers hold for a learner, in this application's names. A value the portal left
     * empty is left out rather than written as a blank: `matric_number` is unique, so an empty string copied
     * twice would collide over nothing, and a name the desk already has is not the feed's to erase.
     *
     * @return array<string, string>
     */
    private function profile(PortalHydrationRun $run, PortalRow $row): array
    {
        $columns = [
            'matric_number' => 'matric_number',
            'source_name' => 'full_name',
            'source_email' => 'institutional_email',
        ];

        $attributes = [];
        foreach ($columns as $column => $field) {
            $value = $row->optional($field);
            if ($value !== null) {
                $attributes[$column] = $value;
            }
        }

        $status = $this->status($run, $row);
        if ($status !== null) {
            $attributes['status'] = $status;
        }

        return $attributes;
    }

    /**
     * A learner state with no status of its own is recorded as the one thing that says the person is not
     * studying right now, and named in the receipt so the owner can decide whether the register grows a case.
     */
    private function status(PortalHydrationRun $run, PortalRow $row): ?string
    {
        $published = $row->optional('status');
        if ($published === null) {
            return null;
        }

        $status = self::STATUSES[$published] ?? StudentStatus::Suspended;
        if ($status->value !== $published) {
            $run->refuse($row->label().': the portal holds them as '.$published.', which these registers record as '.$status->value.'.');
        }

        return $status->value;
    }

    /**
     * @param  array<string, string>  $sessions
     */
    private function registrations(PortalHydrationRun $run, PortalViewFeed $feed, array $sessions): void
    {
        $feed->walk($run, 'student_registrations', function (PortalHydrationRun $run, PortalRow $row) use ($feed, $sessions): void {
            $this->registration($run, $feed, $row, $sessions);
        });
    }

    /**
     * A place in one session for one learner. The programme is a parent the feed reports rather than moves —
     * a re-programming is an officer's act — while the level of study inside the session is the institution's
     * to correct.
     *
     * @param  array<string, string>  $sessions
     */
    private function registration(PortalHydrationRun $run, PortalViewFeed $feed, PortalRow $row, array $sessions): void
    {
        $state = $row->required('registration_status');
        if ($state !== self::LIVE) {
            $run->refuse($row->label().': the portal marks the registration '.$state.', which is not a place in this session.');

            return;
        }

        $student = $feed->refer($run, $row, 'students', ['external_student_id' => $row->required('student_code')]);
        $programme = $feed->refer($run, $row, 'programmes', ['code' => $row->required('programme_code')]);
        $level = $feed->refer($run, $row, 'academic_levels', ['label' => $row->required('level_code')]);
        $session = $this->session($run, $row, $sessions);
        if ($student === null || $programme === null || $level === null || $session === null) {
            return;
        }

        $key = ['student_id' => $student, 'session_id' => $session];
        $run->place($row->view, 'student_sessions', $key, ['programme_id' => $programme, 'level_id' => $level], ['programme_id']);
    }

    /**
     * @param  array<string, string>  $sessions
     */
    private function session(PortalHydrationRun $run, PortalRow $row, array $sessions): ?string
    {
        $code = $row->required('academic_session_code');
        $session = $sessions[$code] ?? null;
        if ($session === null) {
            $run->refuse($row->label().': it registers them in session '.$code.', which the published sessions do not carry.');
        }

        return $session;
    }
}
