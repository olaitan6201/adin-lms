<?php

namespace App\Services\Assessment;

use App\Models\Offering;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

/**
 * The A–F scale of every admission set present in an offering's roster, resolved the way a
 * gradebook activation pins it. A roster without sets returns null and keeps the legacy scale.
 */
final class GradebookSetScales
{
    public function __construct(
        private AdmissionSets $sets,
        private GradeBoundaryScale $scale,
    ) {}

    /**
     * The scales an activation pins. A learner without an accepted placement, or a set without a
     * saved scale, blocks activation because the result could not be placed on any scale.
     *
     * @return array<string, array{version: int, boundaries: list<array{minimum: string, grade: string, points: string}>}>|null
     */
    public function forActivation(Offering $offering): ?array
    {
        $roster = $this->sets->forOffering($offering);
        if ($roster['enrolments']->isEmpty()) {
            return null;
        }

        if ($roster['unplaced'] > 0) {
            throw ValidationException::withMessages([
                'set' => 'Every enrolled learner needs an accepted official placement before the gradebook can be set.',
            ]);
        }

        $scales = [];
        $missing = [];
        foreach ($roster['sets'] as $set) {
            $snapshot = $this->scale->snapshot($set);
            if ($snapshot['version'] === null) {
                $missing[] = $set->label;

                continue;
            }

            $scales[$set->id] = ['version' => $snapshot['version'], 'boundaries' => $snapshot['boundaries']];
        }

        if ($missing !== []) {
            throw ValidationException::withMessages([
                'set' => 'Save grade boundaries for '.Collection::make($missing)->join(', ', ' and ').' before setting the gradebook.',
            ]);
        }

        return $scales === [] ? null : $scales;
    }

    /**
     * The scales submitted items are validated against. An unsaved set is checked against the
     * A–F preset its scale would start from, so the form reports scale errors before activation.
     *
     * @return array<string, array{version: int, boundaries: list<array{minimum: string, grade: string, points: string}>}>|null
     */
    public function forValidation(Offering $offering): ?array
    {
        $roster = $this->sets->forOffering($offering);
        if ($roster['enrolments']->isEmpty()) {
            return null;
        }

        $scales = [];
        foreach ($roster['sets'] as $set) {
            $snapshot = $this->scale->snapshot($set);
            $scales[$set->id] = $snapshot['version'] === null
                ? ['version' => 1, 'boundaries' => ComponentPresets::boundaries()]
                : $snapshot;
        }

        return $scales;
    }
}
