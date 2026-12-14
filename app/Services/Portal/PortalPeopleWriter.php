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
 * The learner standing is recorded as the institution named it rather than as the nearest case, so a person on
 * leave is not filed with one who has stopped studying here. The one exception is visible in the published shape
 * rather than invented here: the view answers a provisional learner as active and carries their real standing in
 * the detail column beside it, which the pass reads back. A state outside that set is the walk's to report as a
 * record that has left the institution, and it never reaches these columns.
 *
 * The portal's personal e-mail, phone, date of birth, gender, nationality and access requirement have no column
 * in these registers, and the feed writes the institutional address only. The picture is a different case: it has
 * a register of its own, and the file key that names it is carried to the photographs pass because the learner row
 * holds nothing to look it up by afterwards.
 */
final class PortalPeopleWriter
{
    /** The registration status that means the learner holds a place in the session. */
    private const string LIVE = 'registered';

    /** The published state that also stands in for a learner the institution holds as provisional. */
    private const string STUDYING = 'active';

    /**
     * Each state the view can name, mapped to the standing of the same name in these registers.
     *
     * @var array<string, StudentStatus>
     */
    private const STATUSES = [
        'active' => StudentStatus::Active,
        'provisional' => StudentStatus::Provisional,
        'on_leave' => StudentStatus::OnLeave,
        'deferred' => StudentStatus::Deferred,
        'suspended' => StudentStatus::Suspended,
        'withdrawn' => StudentStatus::Withdrawn,
        'graduated' => StudentStatus::Graduated,
    ];

    /**
     * @param  array<string, string>  $sessions  the portal's session codes mapped to the records placed for them
     * @return array<string, string> the portal's file keys mapped to the learner whose picture each one is
     */
    public function write(PortalHydrationRun $run, PortalViewFeed $feed, array $sessions): array
    {
        $photographs = $this->learners($run, $feed);
        $this->registrations($run, $feed, $sessions);

        foreach (['students', 'student_sessions'] as $table) {
            $run->record($table);
        }

        return $photographs;
    }

    /**
     * @return array<string, string> the portal's file keys mapped to the learner whose picture each one is
     */
    private function learners(PortalHydrationRun $run, PortalViewFeed $feed): array
    {
        $photographs = [];
        $feed->walk($run, 'students', function (PortalHydrationRun $run, PortalRow $row) use (&$photographs): void {
            $key = ['external_student_id' => $row->required('student_code')];
            $placed = $run->place($row->view, 'students', $key, $this->profile($row));
            $file = $row->optional('photo_file_key');
            if ($placed !== null && $file !== null) {
                $photographs[$file] = $placed;
            }
        });

        return $photographs;
    }

    /**
     * The columns these registers hold for a learner, in this application's names. A value the portal left
     * empty is left out rather than written as a blank: `matric_number` is unique, so an empty string copied
     * twice would collide over nothing, and a name the desk already has is not the feed's to erase.
     *
     * @return array<string, string>
     */
    private function profile(PortalRow $row): array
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

        $status = $this->status($row);
        if ($status !== null) {
            $attributes['status'] = $status;
        }

        return $attributes;
    }

    /**
     * The standing the register holds for one published learner row, or nothing when the view left it out.
     */
    private function status(PortalRow $row): ?string
    {
        $published = $this->standing($row);

        return $published === null ? null : self::STATUSES[$published]->value;
    }

    /**
     * The standing the row carries. A learner the view answers as active is provisional when its detail column
     * says so: the collapse belongs to the published view, and the institution's own wording arrives beside it.
     * A state outside this set never reaches the writer, because the walk reports it as a retired record.
     */
    private function standing(PortalRow $row): ?string
    {
        $published = $row->optional('status');
        if ($published !== self::STUDYING) {
            return $published;
        }

        return $row->optional('status_detail') === StudentStatus::Provisional->value
            ? StudentStatus::Provisional->value
            : $published;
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
