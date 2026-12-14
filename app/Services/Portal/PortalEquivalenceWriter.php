<?php

namespace App\Services\Portal;

use App\Services\Academics\DeliveryLinkAttestation;

/**
 * What an offering answers in a programme's plan.
 *
 * The offering view names a course without naming the programme that requires it, which is the gap this record
 * closes: the portal publishes the requirement key an offering was scheduled against, and the LMS keeps that as
 * an equivalence between the offering and the placement it satisfies. The link points at the plan this feed
 * maintains — version one, the portal publishing no revisions of its own — so an officer's later revision stays
 * a neighbour rather than a target the feed would move.
 *
 * An equivalence needs a person to be confirmed, not merely to exist. `linked_by`, `confirmation_note` and
 * `confirmed_at` are the evidence a delivery officer gives on the desk, so the row arrives without them, which
 * is the shape {@see DeliveryLinkAttestation} reads as awaiting a human. A substitution
 * the portal says someone approved is reported for the same reason: the note names its author, and this feed
 * is no one. Writing through the run rather than the model is deliberate — the record's own guards ask a
 * creating actor to have confirmed the link, which is the officer's act this pass is waiting for.
 */
final class PortalEquivalenceWriter
{
    public function write(PortalHydrationRun $run, PortalViewFeed $feed): void
    {
        $feed->walk($run, 'offering_requirements', function (PortalHydrationRun $run, PortalRow $row) use ($feed): void {
            $this->link($run, $feed, $row);
        });

        $run->record('offering_curriculum_courses');
    }

    private function link(PortalHydrationRun $run, PortalViewFeed $feed, PortalRow $row): void
    {
        $offering = $feed->refer($run, $row, 'offerings', [
            'external_offering_id' => $row->required('offering_code'),
        ]);
        $placement = $this->placement($run, $feed, $row);
        if ($offering === null || $placement === null) {
            return;
        }

        $this->attested($run, $row);
        $key = ['offering_id' => $offering, 'curriculum_course_id' => $placement];
        $run->place($row->view, 'offering_curriculum_courses', $key, [
            'equivalence_reference' => $row->required('requirement_key'),
        ]);
    }

    /**
     * The placement the requirement key names, read as the portal wrote it: programme, level, course. The level
     * is part of the reference the officer reads rather than a column these registers join on, so it is kept in
     * `equivalence_reference` and not matched here.
     */
    private function placement(PortalHydrationRun $run, PortalViewFeed $feed, PortalRow $row): ?string
    {
        $parts = explode('-', $row->required('requirement_key'));
        if (count($parts) !== 3 || $parts[0] === '' || $parts[2] === '') {
            $run->refuse($row->label().': it answers '.$row->required('requirement_key')
                .', which is not a programme, a level and a course.');

            return null;
        }

        $programme = $feed->refer($run, $row, 'programmes', ['code' => $parts[0]]);
        $course = $feed->refer($run, $row, 'courses', ['code' => $parts[2]]);
        $plan = $programme === null
            ? null
            : $feed->refer($run, $row, 'curricula', ['programme_id' => $programme, 'version' => PortalCurriculumWriter::PLAN_VERSION]);
        if ($course === null || $plan === null) {
            return null;
        }

        return $feed->refer($run, $row, 'curriculum_courses', ['curriculum_id' => $plan, 'course_id' => $course]);
    }

    /**
     * A substitution the portal carries an approval for, reported rather than copied: the reason and the staff
     * member are the portal's record of a decision, and the confirmation these registers ask for is this
     * installation's own officer writing it against the link.
     */
    private function attested(PortalHydrationRun $run, PortalRow $row): void
    {
        $reason = $row->optional('substitution_reason');
        $approved = $row->optional('approved_by_staff_code');
        if ($reason === null && $approved === null) {
            return;
        }

        $run->refuse($row->label().': the portal says '.$row->required('requirement_key').' stands in for another course'
            .', approved by '.($approved ?? 'no one the view names')
            .'. The link is placed; the confirmation note belongs to the officer who confirms it.');
    }
}
