<?php

namespace App\Services\Insights;

use App\Enums\ReportFamily;
use App\Enums\ReportScope;

/**
 * Which measures one audience may read at each reporting scope. A scope is published to the
 * desk only when this returns at least one measure for it, so a tab never renders a table the
 * viewer cannot legally read, and no wider grant is inferred from a measure existing elsewhere.
 */
final class ReportScopeAccess
{
    /**
     * The measures this scope publishes for the audience, empty when the audience may not read
     * the scope at all.
     *
     * @return list<ReportFamily>
     */
    public function measures(ReportScope $scope, ReportAudience $audience): array
    {
        return array_values(array_filter(
            $scope->families(),
            fn (ReportFamily $family): bool => $this->reads($scope, $family, $audience),
        ));
    }

    /**
     * The measure a tab opens on: activity where the tab publishes it, else its first published
     * measure.
     *
     * @param  list<ReportFamily>  $measures
     */
    public function preferred(array $measures): ReportFamily
    {
        return in_array(ReportFamily::Activity, $measures, true) ? ReportFamily::Activity : $measures[0];
    }

    private function reads(ReportScope $scope, ReportFamily $family, ReportAudience $audience): bool
    {
        return match (true) {
            $family === ReportFamily::InstitutionUsage => $audience === ReportAudience::Institution,
            $family === ReportFamily::Activity => $this->readsActivity($scope, $audience),
            $family === ReportFamily::Completion || $family === ReportFamily::Engagement => $this->readsCohort($scope, $audience),
            default => $scope === ReportScope::Course,
        };
    }

    /**
     * The combined activity measure is published at the scope its rows are read at:
     * institution-wide, across the caller's units, or per learner.
     */
    private function readsActivity(ReportScope $scope, ReportAudience $audience): bool
    {
        return match ($scope) {
            ReportScope::Institution => $audience === ReportAudience::Institution,
            ReportScope::Unit => $audience === ReportAudience::AcademicUnit,
            ReportScope::Learner => ! $audience->isAggregate(),
            ReportScope::Course => false,
        };
    }

    /**
     * Cohort rollups belong to the unit scope for institutional and academic-unit readers; a
     * course owner or learner reads the same measures for their own offerings.
     */
    private function readsCohort(ReportScope $scope, ReportAudience $audience): bool
    {
        return $scope === ReportScope::Unit ? $audience->isAggregate() : ! $audience->isAggregate();
    }
}
