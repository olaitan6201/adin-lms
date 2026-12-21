<?php

namespace App\Services\Portal;

/**
 * The institution above the programme: faculties, departments, the academic calendar and entry cohorts.
 *
 * These are the registers everything downstream resolves against, and the portal is their authority: it
 * publishes them in this application's vocabulary, so a code such as FOC or CSC reaches faculties.code
 * unchanged. Two shapes need a decision rather than a copy. Sessions are keyed on the label the institution
 * publishes, which is the spelling these registers use, while terms reference the portal's own session code —
 * so the calendar pass keeps that code against the record it placed and hands it to the terms pass. Semesters
 * hold no label of their own, so a term contributes its position inside the session and the dates that bound it.
 *
 * Anything the portal has archived is reported rather than written, because these registers have no retired
 * state to hold it.
 */
final class PortalStructureWriter
{
    /**
     * The calendar as the institution codes it: what the delivery pass resolves a term against and the people
     * pass resolves a session against, so neither has to read the calendar view a second time.
     *
     * @return array{sessions: array<string, string>, terms: array<string, string>}
     */
    public function write(PortalHydrationRun $run, PortalViewFeed $feed): array
    {
        $this->faculties($run, $feed);
        $this->departments($run, $feed);
        $sessions = $this->sessions($run, $feed);
        $terms = $this->semesters($run, $feed, $sessions);
        $this->cohorts($run, $feed);

        $tables = ['faculties', 'departments', 'academic_sessions', 'semesters', 'entry_cohorts'];
        foreach ($tables as $table) {
            $run->record($table);
        }

        return ['sessions' => $sessions, 'terms' => $terms];
    }

    private function faculties(PortalHydrationRun $run, PortalViewFeed $feed): void
    {
        $feed->walk($run, 'faculties', function (PortalHydrationRun $run, PortalRow $row): void {
            $key = ['code' => $row->required('faculty_code')];
            $run->place($row->view, 'faculties', $key, ['name' => $row->required('name')]);
        });
    }

    private function departments(PortalHydrationRun $run, PortalViewFeed $feed): void
    {
        $feed->walk($run, 'departments', function (PortalHydrationRun $run, PortalRow $row) use ($feed): void {
            $key = ['code' => $row->required('department_code')];
            $faculty = $feed->refer($run, $row, 'faculties', ['code' => $row->required('faculty_code')]);
            if ($faculty === null) {
                return;
            }

            $attributes = ['faculty_id' => $faculty, 'name' => $row->required('name')];
            $run->place($row->view, 'departments', $key, $attributes, ['faculty_id']);
        });
    }

    /**
     * @return array<string, string> the portal's session codes mapped to the records placed for them
     */
    private function sessions(PortalHydrationRun $run, PortalViewFeed $feed): array
    {
        $placed = [];
        $feed->walk($run, 'academic_sessions', function (PortalHydrationRun $run, PortalRow $row) use (&$placed): void {
            $span = $run->span($row, 'starts_on', 'ends_on');
            if ($span === null) {
                return;
            }

            $id = $run->place($row->view, 'academic_sessions', ['label' => $row->required('label')], $span);
            if ($id !== null) {
                $placed[$row->required('session_code')] = $id;
            }
        });

        return $placed;
    }

    /**
     * @param  array<string, string>  $sessions
     * @return array<string, string> the portal's term codes mapped to the semesters placed for them
     */
    private function semesters(PortalHydrationRun $run, PortalViewFeed $feed, array $sessions): array
    {
        $terms = [];
        $feed->walk($run, 'terms', function (PortalHydrationRun $run, PortalRow $row) use ($sessions, &$terms): void {
            $code = $row->required('session_code');
            $session = $sessions[$code] ?? null;
            if ($session === null) {
                $run->refuse($row->label().': the term belongs to session '.$code.', which the published sessions do not carry.');

                return;
            }

            $span = $run->span($row, 'starts_on', 'ends_on');
            $position = $run->whole($row, 'position');
            if ($span === null || $position === null) {
                return;
            }

            $key = ['session_id' => $session, 'position' => $position];
            $id = $run->place($row->view, 'semesters', $key, $span);
            if ($id !== null) {
                $terms[$row->required('term_code')] = $id;
            }
        });

        return $terms;
    }

    private function cohorts(PortalHydrationRun $run, PortalViewFeed $feed): void
    {
        $feed->walk($run, 'cohorts', function (PortalHydrationRun $run, PortalRow $row): void {
            $key = ['code' => $row->required('cohort_code')];
            $run->place($row->view, 'entry_cohorts', $key, ['label' => $row->required('label')]);
        });
    }
}
