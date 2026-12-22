<?php

namespace App\Services\Portal;

use App\Models\User;
use App\Services\Academics\OfficialPlacementRegister;
use App\Services\Academics\PlacementCsvRow;
use Illuminate\Validation\ValidationException;

/**
 * A current registration as the portal publishes it, handed to the placement queue a registrar reviews.
 *
 * Ordinary hydration records that a learner holds a place in a session, but it cannot make that a placement: an
 * accepted placement moves the curriculum a learner is studied under, and only a person holding registrar authority
 * decides that. So this resolves the published standing into the tuple the register reviews and leaves the row for
 * the desk. Nothing here approves — the acceptance action, its pin and its authority stay the officer's, and a
 * handed snapshot unlocks no enrolment context until one is taken.
 *
 * Rows are read and resolved before any is handed, because handing takes row locks here while the portal is a
 * second connection on a second server; a handover that wrote between two source reads would hold the publisher's
 * snapshot open across its own work. Both passes over the published registrations are pinned inside one read of the
 * feed instead, so the count a learner's open registrations are weighed against answers from the moment the rows
 * handed came from. The sequence a tuple is reviewed at is the register's to choose, so a snapshot
 * arrives numberless and the counter the publisher stamps never orders it.
 *
 * A registration the portal has closed is counted as history rather than handed, and a learner the portal holds in
 * two open registrations is named for an officer to settle: choosing between them here would be this handover
 * deciding which one places the person. Both are reported as the limit of what this route covers.
 */
final class PortalPlacementHandover
{
    /** The published standing that means the learner holds the place the registration names. */
    private const string LIVE = 'registered';

    public function __construct(
        private readonly PortalReader $reader,
        private readonly PortalPlacementTuples $tuples,
        private readonly OfficialPlacementRegister $register,
    ) {}

    /**
     * Every current registration the portal publishes, resolved and handed to the review queue.
     *
     * @return array{queued: int, current: int, retired: int, gaps: list<string>} the review items placed — in a
     *                                                                            preview, the ones this handover would place — the registrations the queue already ends on, the
     *                                                                            closed standing left as history, and the records a person has to settle first
     */
    public function hand(User $actor, bool $writes): array
    {
        [$handed, $retired, $gaps] = $this->reader->pinned(function (): array {
            return $this->stated($this->openRegistrations());
        });

        [$queued, $current] = $this->queue($actor, $handed, $writes, $gaps);

        return ['queued' => $queued, 'current' => $current, 'retired' => $retired, 'gaps' => $gaps];
    }

    /**
     * How many open registrations each learner holds. One row cannot say whether its learner has another, and a
     * tuple handed for a person the portal registers twice would be a guess about which one places them, so the
     * count is taken on a pass of its own.
     *
     * @return array<string, int>
     */
    private function openRegistrations(): array
    {
        $counts = [];
        foreach ($this->reader->rows('student_registrations') as $row) {
            $learner = $row->optional('student_code');
            if ($learner !== null && $this->open($row)) {
                $counts[$learner] = ($counts[$learner] ?? 0) + 1;
            }
        }

        return $counts;
    }

    /** A standing the institution holds now: the place is live and the portal has not dated its end. */
    private function open(PortalRow $row): bool
    {
        return $row->optional('registration_status') === self::LIVE && $row->optional('effective_to') === null;
    }

    /**
     * The published registrations sorted into tuples to hand, standing left as history, and rows a person has to
     * settle before they can be reviewed.
     *
     * @param  array<string, int>  $open
     * @return array{0: list<PlacementCsvRow>, 1: int, 2: list<string>}
     */
    private function stated(array $open): array
    {
        [$handed, $gaps, $retired] = [[], [], 0];

        foreach ($this->reader->rows('student_registrations') as $row) {
            $standing = $row->optional('registration_status');
            if ($row->optional('registration_code') === null) {
                $gaps[] = 'student_registrations: a row names no registration code, which is what one placement is recorded under.';
            } elseif ($standing !== self::LIVE) {
                $gaps[] = $row->label().': the portal marks the registration '.($standing ?? 'with no standing').', which is not a standing to hand for review.';
            } elseif ($row->optional('effective_to') !== null) {
                $retired++;
            } else {
                [$snapshot, $reason] = $this->settled($row, $open);
                if ($snapshot === null) {
                    $gaps[] = $reason;
                } else {
                    $handed[] = $snapshot;
                }
            }
        }

        return [$handed, $retired, $gaps];
    }

    /**
     * The tuple one registration states, or the reason it waits for a person: a learner the portal registers in
     * more than one open registration stops here, and a part nothing answers stops in the resolver.
     *
     * @param  array<string, int>  $open
     * @return array{0: ?PlacementCsvRow, 1: ?string}
     */
    private function settled(PortalRow $row, array $open): array
    {
        $learner = $row->optional('student_code');
        $held = $learner === null ? 0 : ($open[$learner] ?? 0);
        if ($held > 1) {
            return [null, $row->label().': the portal holds '.$held.' open registrations for this learner, and a person decides which one places them.'];
        }

        return $this->tuples->resolve($row);
    }

    /**
     * Hand each resolved tuple to the queue, which gives it the place after the last row that registration holds.
     * A tuple the queue already ends on is counted as current rather than queued again, so replaying an unchanged
     * export leaves an officer nothing to read twice; a preview weighs the same answer without taking the lock.
     *
     * @param  list<PlacementCsvRow>  $handed
     * @param  list<string>  $gaps
     * @return array{0: int, 1: int}
     */
    private function queue(User $actor, array $handed, bool $writes, array &$gaps): array
    {
        [$queued, $current] = [0, 0];

        foreach ($handed as $snapshot) {
            if (! $writes) {
                if ($this->register->current($snapshot)) {
                    $current++;
                } else {
                    $queued++;
                }

                continue;
            }

            try {
                if ($this->register->queueNext($actor, $snapshot) === null) {
                    $current++;
                } else {
                    $queued++;
                }
            } catch (ValidationException $error) {
                $reason = $error->errors()['placement'][0] ?? $error->getMessage();
                $gaps[] = $snapshot->registrationId.': the register will not take the tuple yet: '.$reason;
            }
        }

        return [$queued, $current];
    }
}
