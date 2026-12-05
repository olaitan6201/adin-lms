<?php

namespace App\Services\Assessment;

use App\Models\AcademicSession;
use App\Models\EntryCohort;
use App\Models\Offering;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

/**
 * The A–F scale every admission set present in an offering's roster pins on activation. A cohort's
 * own override wins; otherwise the scale saved for the academic session it was admitted into. A
 * roster without sets returns null and keeps the legacy scale.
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
            $snapshot = $this->scale->effective($set, $roster['sessions'][$set->id] ?? null);
            if ($snapshot['version'] === null) {
                $missing[$this->label($set, $roster['sessions'][$set->id] ?? null)] = true;

                continue;
            }

            $scales[$set->id] = ['version' => $snapshot['version'], 'boundaries' => $snapshot['boundaries']];
        }

        if ($missing !== []) {
            throw ValidationException::withMessages([
                'set' => 'Save grade boundaries for '.Collection::make(array_keys($missing))->join(', ', ' and ').' before setting the gradebook.',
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
            $snapshot = $this->scale->effective($set, $roster['sessions'][$set->id] ?? null);
            $scales[$set->id] = $snapshot['version'] === null
                ? ['version' => 1, 'boundaries' => ComponentPresets::boundaries()]
                : $snapshot;
        }

        return $scales;
    }

    private function label(EntryCohort $cohort, ?AcademicSession $session): string
    {
        return $session?->label ?? $cohort->label;
    }
}
