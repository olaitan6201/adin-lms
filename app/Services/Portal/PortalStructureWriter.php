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
 *
 * A calendar row can also arrive without its window: the published view derives a session's dates from the way
 * the institution spelled its year, so a name it cannot read leaves the row silent rather than wrong. The year and
 * the position within it are the identifiers the whole delivery resolves, and the window is scheduling policy the
 * institution may not have settled, so the load keeps them apart. It writes no day the portal did not publish and
 * erases no day an officer set; a record these registers already hold is read back and lands the rows beneath it,
 * and a record nobody has opened is reported, because these columns hold no empty.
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
            $key = ['label' => $row->required('label')];
            $span = $run->span($row, 'starts_on', 'ends_on');
            $id = $span === null
                ? $this->windowless($run, $row, 'academic_sessions', $key, 'session')
                : $run->place($row->view, 'academic_sessions', $key, $span);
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

            $position = $run->whole($row, 'position');
            if ($position === null) {
                return;
            }

            $key = ['session_id' => $session, 'position' => $position];
            $span = $run->span($row, 'starts_on', 'ends_on');
            $id = $span === null
                ? $this->windowless($run, $row, 'semesters', $key, 'term')
                : $run->place($row->view, 'semesters', $key, $span);
            if ($id !== null) {
                $terms[$row->required('term_code')] = $id;
            }
        });

        return $terms;
    }

    /**
     * A calendar row the portal publishes without windows: the identifier is answered apart from the scheduling
     * policy, so a record an officer has opened is read back and still lands the rows beneath it, and one nobody
     * has opened is left unlanded because these columns hold no empty.
     *
     * @param  array<string, mixed>  $key
     */
    private function windowless(PortalHydrationRun $run, PortalRow $row, string $table, array $key, string $thing): ?string
    {
        $held = $run->id($table, $key);
        $run->refuse($row->label().': the portal publishes no window for the '.$thing.', so '.($held === null
            ? 'it is not landed and every row beneath it is reported beside it.'
            : 'the dates these registers hold for it stand.'));

        return $held;
    }

    private function cohorts(PortalHydrationRun $run, PortalViewFeed $feed): void
    {
        $feed->walk($run, 'cohorts', function (PortalHydrationRun $run, PortalRow $row): void {
            $key = ['code' => $row->required('cohort_code')];
            $run->place($row->view, 'entry_cohorts', $key, ['label' => $row->required('label')]);
        });
    }
}
