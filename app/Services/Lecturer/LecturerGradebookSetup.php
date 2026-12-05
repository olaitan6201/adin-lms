<?php

namespace App\Services\Lecturer;

use App\Models\Offering;
use App\Services\Assessment\AdmissionSets;
use App\Services\Assessment\ComponentPresets;
use App\Services\Assessment\GradeBoundaryScale;

/**
 * The starting point of a lecturer's gradebook configuration: the five components the prototype
 * offers, each with its default percentage, and the A–F scale each admission set in the roster is
 * graded on. The lecturer enables components and sets percentages; the scale is read-only here.
 */
final class LecturerGradebookSetup
{
    public function __construct(
        private readonly GradeBandDisplay $display,
        private readonly GradeBoundaryScale $scale,
        private readonly AdmissionSets $sets,
    ) {}

    /** @return array<string, mixed> */
    public function build(Offering $offering): array
    {
        $roster = $this->sets->forOffering($offering);
        $blockers = [];
        $sets = [];
        foreach ($roster['sets'] as $set) {
            $session = $roster['sessions'][$set->id] ?? null;
            $snapshot = $this->scale->effective($set, $session);
            if ($snapshot['version'] === null) {
                $blockers[] = 'Save grade boundaries for '.($session?->label ?? $set->label).' before setting the gradebook.';
            }

            $sets[] = [
                'id' => $set->id,
                'code' => $set->code,
                'label' => $set->label,
                'version' => $snapshot['version'],
                'bands' => $this->display->rows($snapshot['boundaries']),
            ];
        }

        if ($roster['unplaced'] > 0) {
            $blockers[] = 'Every enrolled learner needs an accepted official placement before the gradebook can be set.';
        }

        return [
            'components' => array_map(fn (array $component): array => [
                'key' => $component['key'],
                'title' => $component['title'],
                'weight' => $component['weight'],
            ], ComponentPresets::all()),
            'boundaries' => count($sets) === 1
                ? $sets[0]['bands']
                : $this->display->rows(ComponentPresets::boundaries()),
            'sets' => $sets,
            'blockers' => $blockers,
        ];
    }
}
