<?php

namespace App\Http\Controllers;

use App\Enums\ReportFamily;
use App\Enums\ReportScope;
use App\Http\Requests\InsightFilterRequest;
use App\Models\User;
use App\Services\Insights\AcademicInsights;
use App\Services\Insights\CohortReports;
use App\Services\Insights\ExportFormat;
use App\Services\Insights\InsightExport;
use App\Services\Insights\InsightScope;
use App\Services\Insights\InsightTable;
use App\Services\Insights\InstitutionUsage;
use App\Services\Insights\ReportAudience;
use App\Services\Insights\ReportContext;
use App\Services\Insights\ReportLimit;
use App\Services\Insights\ReportScopes;
use App\Services\Insights\ReportSelection;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

final class ReportController
{
    public function __construct(
        private AcademicInsights $insights,
        private CohortReports $cohorts,
        private InsightScope $scope,
        private ReportSelection $selection,
        private InstitutionUsage $usage,
        private ReportScopes $reports,
    ) {}

    public function page(InsightFilterRequest $request, ReportContext $context): Response
    {
        $audience = $this->scope->audience($request->user());
        $chosen = $this->resolve($request, $audience);
        $filters = $request->safe()->except(['family', 'scope']);
        $error = null;
        try {
            $table = $this->table($request->user(), $audience, $filters, $chosen['family']);
        } catch (ReportLimit $exception) {
            $error = $exception->getMessage();
            $table = new InsightTable;
        }

        $presentation = $context->forUser($request->user(), $audience);

        return Inertia::render('Insights/Reports', [
            'audience' => $presentation['label'],
            'reportScope' => $presentation['scope'],
            'canViewInstitutionUsage' => $audience === ReportAudience::Institution,
            'options' => $chosen['family'] === ReportFamily::InstitutionUsage
                ? null : $this->selection->options($request->user(), $audience, $filters),
            'filters' => $filters,
            ...$this->reports->payload($audience, $chosen['scope']),
            'family' => $chosen['family']->value,
            'columns' => $table->columns, 'table' => ['rows' => $table->rows, 'totals' => $table->totals],
            'limitMessage' => $error,
        ]);
    }

    public function export(InsightFilterRequest $request, ExportFormat $format, InsightExport $export): HttpResponse
    {
        $audience = $this->scope->audience($request->user());
        $chosen = $this->resolve($request, $audience);

        return $export->download(
            $this->table($request->user(), $audience, $request->safe()->except(['family', 'scope']), $chosen['family']),
            $format,
        );
    }

    /**
     * The scope and measure the request reads, refused before any row is built.
     *
     * @return array{scope: ReportScope, family: ReportFamily}
     */
    private function resolve(InsightFilterRequest $request, ReportAudience $audience): array
    {
        return $this->reports->resolve(
            $audience,
            $request->enum('scope', ReportScope::class),
            $request->enum('family', ReportFamily::class),
        );
    }

    /**
     * @param  array{session?:string,term?:string,offering?:string}  $filters
     */
    private function table(User $user, ReportAudience $audience, array $filters, ReportFamily $family): InsightTable
    {
        return match ($family) {
            ReportFamily::InstitutionUsage => $this->usage->report($audience, $filters),
            ReportFamily::Activity => $this->insights->build($user, $filters)->table,
            ReportFamily::Completion => $this->cohorts->completion($user, $audience, $filters),
            ReportFamily::Engagement => $this->cohorts->engagement($user, $audience, $filters),
            ReportFamily::Attendance => $this->cohorts->attendance($user, $audience, $filters),
            ReportFamily::Examinations => $this->cohorts->examinations($user, $audience, $filters),
        };
    }
}
