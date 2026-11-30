<?php

namespace App\Services\Insights;

use App\Enums\ReportFamily;
use App\Enums\ReportScope;

/**
 * Decides which reporting scopes one audience may open and which measures a published
 * scope carries. A scope never reaches the page for data the viewer is not entitled to:
 * an unpublished tab is refused at the HTTP boundary instead of being rendered as a
 * disabled control, and the screen states the gap in visible copy.
 */
final class ReportScopes
{
    public function __construct(private readonly ReportScopeAccess $access) {}

    /**
     * The tabs the audience may open, in institution-to-learner order. Course scope always
     * publishes, so every audience lands on at least one tab.
     *
     * @return list<ReportScope>
     */
    public function published(ReportAudience $audience): array
    {
        return array_values(array_filter(
            ReportScope::cases(),
            fn (ReportScope $scope): bool => $this->measures($scope, $audience) !== [],
        ));
    }

    /**
     * Resolve the requested tab and measure against the audience's entitlement. A tab the
     * audience may not open is refused; a measure published at another scope is a bad
     * combination rather than a wider grant.
     *
     * @return array{scope: ReportScope, family: ReportFamily}
     */
    public function resolve(ReportAudience $audience, ?ReportScope $requested, ?ReportFamily $family): array
    {
        $open = $this->published($audience);

        if ($requested !== null) {
            return $this->fromScope($requested, $family, $open, $audience);
        }

        if ($family !== null) {
            return $this->fromFamily($family, $open, $audience);
        }

        $scope = $this->landing($open, $audience);

        return ['scope' => $scope, 'family' => $this->preferred($this->measures($scope, $audience))];
    }

    /**
     * The page contract: one entry per reachable tab, and the visible reason for every
     * tab this audience is not shown.
     *
     * @return array{scope: string, scopes: list<array{id: string, label: string, blurb: string, fallback: string, families: list<string>}>, withheldScopes: list<array{label: string, reason: string}>}
     */
    public function payload(ReportAudience $audience, ReportScope $active): array
    {
        $open = $this->published($audience);
        $withheld = array_values(array_filter(
            ReportScope::cases(),
            fn (ReportScope $scope): bool => ! in_array($scope, $open, true),
        ));

        return [
            'scope' => $active->value,
            'scopes' => array_map(function (ReportScope $scope) use ($audience): array {
                $measures = $this->measures($scope, $audience);

                return [
                    'id' => $scope->value,
                    'label' => $scope->label(),
                    'blurb' => $scope->blurb(),
                    'fallback' => $this->preferred($measures)->value,
                    'families' => array_map(fn (ReportFamily $family): string => $family->value, $measures),
                ];
            }, $open),
            'withheldScopes' => array_map(fn (ReportScope $scope): array => [
                'label' => $scope->label(),
                'reason' => $this->reason($scope, $audience),
            ], $withheld),
        ];
    }

    /**
     * @param  list<ReportScope>  $open
     * @return array{scope: ReportScope, family: ReportFamily}
     */
    private function fromScope(ReportScope $requested, ?ReportFamily $family, array $open, ReportAudience $audience): array
    {
        abort_unless(in_array($requested, $open, true), 403, 'This reporting scope is outside your access.');
        $measures = $this->measures($requested, $audience);
        $selected = $family ?? $this->preferred($measures);
        abort_unless(in_array($selected, $measures, true), 422, 'This measure is not published under the selected reporting scope.');

        return ['scope' => $requested, 'family' => $selected];
    }

    /**
     * A measure named without a tab opens the tab that publishes it, which keeps every
     * report link written before scopes existed working.
     *
     * @param  list<ReportScope>  $open
     * @return array{scope: ReportScope, family: ReportFamily}
     */
    private function fromFamily(ReportFamily $family, array $open, ReportAudience $audience): array
    {
        foreach ($open as $scope) {
            if (in_array($family, $this->measures($scope, $audience), true)) {
                return ['scope' => $scope, 'family' => $family];
            }
        }

        abort(403, 'This report is outside your reporting scope.');
    }

    /**
     * @param  list<ReportScope>  $open
     */
    private function landing(array $open, ReportAudience $audience): ReportScope
    {
        foreach ($open as $scope) {
            if (in_array(ReportFamily::Activity, $this->measures($scope, $audience), true)) {
                return $scope;
            }
        }

        return $open[0];
    }

    /**
     * @return list<ReportFamily>
     */
    private function measures(ReportScope $scope, ReportAudience $audience): array
    {
        return $this->access->measures($scope, $audience);
    }

    /**
     * @param  list<ReportFamily>  $measures
     */
    private function preferred(array $measures): ReportFamily
    {
        return $this->access->preferred($measures);
    }

    private function reason(ReportScope $scope, ReportAudience $audience): string
    {
        return match (true) {
            $scope === ReportScope::Learner => 'Learner-level rows are published to the learner and to the course owner. Reporting for your account stops at the unit and the course.',
            $scope === ReportScope::Institution && $audience === ReportAudience::AcademicUnit => 'Institution-wide populations are published to accounts with roster-wide access. This screen covers the units you are assigned.',
            $scope === ReportScope::Institution => 'Institution-wide populations are published to institutional roles. This screen covers the courses you are assigned to.',
            default => 'Faculty and department rollups are published to institutional and academic-unit roles. This screen covers the offerings you are assigned to.',
        };
    }
}
