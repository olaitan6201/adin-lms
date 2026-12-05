<?php

namespace App\Services\Assessment;

use App\Models\GradeBoundary;
use App\Models\GradingPolicy;
use App\Models\Offering;
use App\Models\User;

/**
 * Writes a versioned grading policy for an offering: the rounding rule, the versioned set scales
 * it pins and one boundary row per grade in each group. Legacy single-scale policies keep a
 * NULL cohort, so they read exactly as before.
 */
final class GradebookPolicyWriter
{
    public function write(
        Offering $offering,
        array $data,
        ?GradingPolicy $previous,
        User $actor,
        string $name,
        ?string $reason = null,
    ): GradingPolicy {
        $version = 1 + max((int) $previous?->version, (int) GradingPolicy::where('name', $name)->max('version'));
        $groups = $data['boundary_groups'] ?? [[
            'cohort_id' => null,
            'version' => $data['grade_scale_version'] ?? null,
            'boundaries' => $data['boundaries'] ?? [],
        ]];

        $scaleVersions = [];
        foreach ($groups as $group) {
            if ($group['cohort_id'] !== null && $group['version'] !== null) {
                $scaleVersions[$group['cohort_id']] = $group['version'];
            }
        }

        $policy = GradingPolicy::forceCreate([
            'name' => $name,
            'version' => $version,
            'grade_scale_version' => count($groups) === 1 ? ($groups[0]['version'] ?? null) : null,
            'scale_versions' => $scaleVersions === [] ? null : $scaleVersions,
            'rounding_rule' => $data['rounding']->value,
            'offering_id' => $offering->id,
            'supersedes_id' => $previous?->id,
            'created_by' => $actor->id,
            'created_at' => now(),
            'amendment_reason' => $reason,
        ]);
        foreach ($groups as $group) {
            foreach ($group['boundaries'] as $boundary) {
                GradeBoundary::forceCreate([
                    'policy_id' => $policy->id,
                    'entry_cohort_id' => $group['cohort_id'],
                    'minimum_percent' => $boundary['minimum'],
                    'grade' => $boundary['grade'],
                    'points' => $boundary['points'] ?? null,
                ]);
            }
        }

        return $policy;
    }
}
