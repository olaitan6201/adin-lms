<?php

namespace App\Services\Portal;

use App\Enums\OfferingStatus;
use App\Services\Academics\OfferingLifecycle;
use Illuminate\Support\Facades\DB;

/**
 * The delivery register: an offering the institution scheduled, arriving as the draft a desk finishes.
 *
 * The portal names an offering with its own code, and that code is what this application and the roster feed
 * both key `offerings` on, so an institution-scheduled offering and a hand-intake one share the table without
 * re-keying each other. Three values are copied rather than minted: the term it runs in, the section the
 * registrar assigned, and the delivery mode. Where the portal publishes no term, no section or no mode, the
 * column is left as the delivery desk holds it rather than blanked over.
 *
 * The rest of the row has no column to land in, and each gap is named rather than papered over. `title`
 * belongs to the course revision and the curriculum placement rather than to the offering. `planned_capacity`,
 * `registered_count`, `mode_of_study`, `campus_code` and the teaching window describe a delivery these
 * registers do not hold. `curriculum_course_id` cannot be resolved because the view names a course without
 * naming the programme that requires it, and `coordinator_staff_code` names a person this application can only
 * know once a lecturer record exists for them. Those two gaps are what keeps publication out of reach:
 * {@see OfferingLifecycle} needs a placement and a teaching allocation, so an imported offering stays a draft
 * and an officer publishes it from the delivery desk.
 */
final class PortalOfferingWriter
{
    /**
     * @param  array<string, string>  $terms  the portal's term codes mapped to the semesters placed for them
     * @return array<string, string|null> the portal's offering codes mapped to the session each one runs in, which
     *                                    is what the roster pass checks an enrolment's registration against
     */
    public function write(PortalHydrationRun $run, PortalViewFeed $feed, array $terms): array
    {
        $delivered = [];
        $feed->walk($run, 'offerings', function (PortalHydrationRun $run, PortalRow $row) use ($terms, &$delivered): void {
            $delivered[$row->required('offering_code')] = $this->offering($run, $row, $terms);
        });

        $run->record('offerings');

        return $delivered;
    }

    /**
     * The offering is placed and the session the portal says it runs in is handed back beside it. A registration is
     * proved against a session, so the roster pass needs the pair; the offering keeps its row either way, because the
     * code is what the roster feed resolves the same class by, and a class sequenced in no year is named by the
     * enrolment that tries to lean on it rather than dropped here.
     *
     * @param  array<string, string>  $terms
     */
    private function offering(PortalHydrationRun $run, PortalRow $row, array $terms): ?string
    {
        $key = ['external_offering_id' => $row->required('offering_code')];
        $attributes = ['status' => OfferingStatus::Draft->value];
        $parents = ['status'];

        $section = $row->optional('section_code');
        if ($section !== null) {
            $attributes['section'] = $section;
        }

        $semester = $this->semester($run, $row, $terms);
        if ($semester !== null) {
            $attributes['semester_id'] = $semester;

            // An offering the desk has not scheduled yet is a gap the feed fills with the term the portal
            // published. One that already names a semester keeps it: the calendar a person chose is not news.
            if ($this->scheduled($key)) {
                $parents[] = 'semester_id';
            }
        }

        $mode = $this->mode($run, $row);
        if ($mode !== null) {
            $attributes['delivery_mode'] = $mode;
        }

        $run->place($row->view, 'offerings', $key, $attributes, $parents);

        $sequenced = $row->optional('academic_session_code');

        return $sequenced === '' ? null : $sequenced;
    }

    /**
     * Whether the delivery register already places this offering in a semester.
     *
     * @param  array<string, mixed>  $key
     */
    private function scheduled(array $key): bool
    {
        return DB::table('offerings')->where($key)->whereNotNull('semester_id')->exists();
    }

    /**
     * A term the published calendar does not carry leaves the offering without one rather than without a row:
     * the code is what the roster feed resolves the same offering by, so the register keeps the identity and
     * reports the missing date. A row the portal publishes with no term at all is absence rather than news, and
     * is left as the desk holds it.
     *
     * @param  array<string, string>  $terms
     */
    private function semester(PortalHydrationRun $run, PortalRow $row, array $terms): ?string
    {
        $code = $row->optional('term_code');
        if ($code === null) {
            return null;
        }

        $semester = $terms[$code] ?? null;
        if ($semester === null) {
            $run->refuse($row->label().': it runs in term '.$code.', which the published calendar does not carry.');
        }

        return $semester;
    }

    /**
     * Delivery mode is a closed set here, so a value the portal invents is reported and the offering is placed
     * without one instead of being dropped, and never written into a column the desks cast to an enum.
     */
    private function mode(PortalHydrationRun $run, PortalRow $row): ?string
    {
        $mode = $row->optional('delivery_mode');
        if ($mode === null || in_array($mode, OfferingLifecycle::MODES, true)) {
            return $mode;
        }

        $run->refuse($row->label().': the portal runs it as '.$mode.', which is not a delivery mode these registers hold.');

        return null;
    }
}
