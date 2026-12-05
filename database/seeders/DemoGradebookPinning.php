<?php

namespace Database\Seeders;

use App\Enums\Assessment\RoundingRule;
use App\Models\Gradebook;
use App\Models\GradingPolicy;
use App\Models\Offering;
use App\Models\User;
use App\Services\Assessment\AdmissionSets;
use App\Services\Assessment\GradebookPolicyWriter;
use App\Services\Assessment\GradeBoundaryScale;

/**
 * Pins a demo gradebook to the A–F scale of every admission set in its roster, exactly as a real
 * activation writes it; there is no shared course-wide policy. An already pinned policy is kept,
 * so reseeding adds no versions.
 */
final class DemoGradebookPinning
{
    /**
     * A course-wide policy is not a predecessor: the offering-scoped policy replaces it rather
     * than succeeding it.
     */
    public function book(Offering $course, User $actor): Gradebook
    {
        $groups = $this->groups($course);
        $book = Gradebook::where('offering_id', $course->id)->first();
        $current = $book?->policy;
        $previous = $current?->offering_id === null ? null : $current;

        $policy = $previous !== null && $this->matches($previous, $groups)
            ? $previous
            : app(GradebookPolicyWriter::class)->write(
                $course,
                ['rounding' => RoundingRule::HalfUp, 'boundary_groups' => $groups],
                $previous,
                $actor,
                'Offering '.$course->id,
                $current === null ? null : 'Pinned to the admission set scale.',
            );

        if ($book === null) {
            $book = Gradebook::forceCreate(['offering_id' => $course->id, 'policy_id' => $policy->id]);
        } elseif ($book->policy_id !== $policy->id) {
            $book->forceFill(['policy_id' => $policy->id])->save();
        }

        return $book;
    }

    /**
     * The effective scale of every admission set present in the roster, keyed for the policy writer.
     *
     * @return list<array{cohort_id: string, version: int, boundaries: list<array{minimum: string, grade: string, points: string}>}>
     */
    private function groups(Offering $course): array
    {
        $roster = app(AdmissionSets::class)->forOffering($course);
        $scale = app(GradeBoundaryScale::class);
        $groups = [];

        foreach ($roster['sets'] as $set) {
            $snapshot = $scale->effective($set, $roster['sessions'][$set->id] ?? null);
            if ($snapshot['version'] === null) {
                continue;
            }

            $groups[] = [
                'cohort_id' => $set->id,
                'version' => $snapshot['version'],
                'boundaries' => $snapshot['boundaries'],
            ];
        }

        return $groups;
    }

    /**
     * @param  list<array{cohort_id: string, version: int, boundaries: list<array{minimum: string, grade: string, points: string}>}>  $groups
     */
    private function matches(GradingPolicy $policy, array $groups): bool
    {
        $versions = [];
        foreach ($groups as $group) {
            $versions[$group['cohort_id']] = $group['version'];
        }

        return ($policy->scale_versions ?? []) == $versions;
    }
}
