<?php

namespace App\Services\Portal;

use App\Services\Academics\DeliveryLinkAttestation;
use Illuminate\Support\Facades\DB;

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
    public function __construct(private readonly PortalRequirementIndex $requirements) {}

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
     * The placement the published requirement names, taken from the row the view publishes under that key: its
     * programme, its level, its course. {@see PortalRequirementIndex} reads the tuple rather than the key's
     * spelling, because a key the portal minted is a name and not a sentence, and a link drawn from whatever
     * halves a split leaves behind is a wrong answer that reads as a right one.
     *
     * The level travels with the programme and the course. A placement is keyed by its course inside a plan, so a
     * programme that requires one unit at two levels leaves a single row holding the reading the walk reached
     * first; a link drawn against the other reading of that course is refused rather than placed.
     */
    private function placement(PortalHydrationRun $run, PortalViewFeed $feed, PortalRow $row): ?string
    {
        $name = $row->required('requirement_key');
        $requirement = $this->requirements->requirement($name);
        if ($requirement === null) {
            $run->refuse($row->label().': '.$this->requirements->reason($name).', so the offering is left unlinked.');

            return null;
        }

        $programme = $feed->refer($run, $row, 'programmes', ['code' => $requirement['programme']]);
        $core = $feed->refer($run, $row, 'academic_programmes', ['code' => $requirement['programme']]);
        $course = $feed->refer($run, $row, 'courses', ['code' => $requirement['course']]);
        $stage = $core === null ? null : $this->stage($run, $row, $core, $requirement);
        $plan = $programme === null ? null : $feed->refer($run, $row, 'curricula', [
            'programme_id' => $programme,
            'version' => PortalCurriculumWriter::PLAN_VERSION,
        ]);
        if ($course === null || $plan === null || $stage === null) {
            return null;
        }

        $key = ['curriculum_id' => $plan, 'course_id' => $course];
        $placement = $feed->refer($run, $row, 'curriculum_courses', $key);
        if ($placement === null) {
            return null;
        }

        return $this->answers($run, $row, $key, $placement, $stage, $requirement);
    }

    /**
     * The programme's record of the level its requirement sits at, reported in the codes the portal published. A
     * reference looked up by local id names its absence with a uuid, which an officer cannot match to the
     * requirement the receipt carries.
     *
     * @param  array{programme: string, level: string, course: string}  $requirement
     */
    private function stage(PortalHydrationRun $run, PortalRow $row, string $core, array $requirement): ?string
    {
        $stage = $run->id('programme_levels', ['academic_programme_id' => $core, 'code' => $requirement['level']]);
        if ($stage === null) {
            $run->refuse($row->label().': answers '.$requirement['programme'].' at level '.$requirement['level']
                .', which the programme does not carry, so the offering is left unlinked.');
        }

        return $stage;
    }

    /**
     * @param  array<string, mixed>  $key
     * @param  array{programme: string, level: string, course: string}  $requirement
     */
    private function answers(PortalHydrationRun $run, PortalRow $row, array $key, string $placement, string $stage, array $requirement): ?string
    {
        $held = $this->heldLevel($run, $key, $placement);
        if ($held === null || $held === $stage) {
            return $placement;
        }

        $run->refuse($row->label().': the plan holds '.$requirement['course'].' at a level other than '
            .$requirement['level'].', which '.$requirement['programme'].' does not require of that unit'
            .', so the offering is left unlinked for an officer to reconcile.');

        return null;
    }

    /**
     * The level the placement carries, from what this run wrote for it or — when the register already held the
     * placement the feed found — from the row itself. A placement nobody has put at a level cannot disagree with
     * the requirement that names one.
     *
     * @param  array<string, mixed>  $key
     */
    private function heldLevel(PortalHydrationRun $run, array $key, string $placement): ?string
    {
        $written = $run->written('curriculum_courses', $key)['programme_level_id'] ?? null;
        if ($written !== null || PortalHydrationValues::pending($placement)) {
            return $written === null ? null : (string) $written;
        }

        $stored = DB::table('curriculum_courses')->where('id', $placement)->value('programme_level_id');

        return $stored === null ? null : (string) $stored;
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
