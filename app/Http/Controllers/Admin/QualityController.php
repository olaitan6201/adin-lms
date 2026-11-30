<?php

namespace App\Http\Controllers\Admin;

use App\Http\Requests\Admin\DecideQualityFindingRequest;
use App\Http\Requests\Admin\ExportQualityReportRequest;
use App\Http\Requests\Admin\RunQualityChecksRequest;
use App\Http\Resources\Admin\QualityDeskResource;
use App\Http\Resources\Admin\QualityEvidenceResource;
use App\Models\QualityFinding;
use App\Models\QualityRun;
use App\Services\Academics\QualityEvidence;
use App\Services\Quality\ComplianceRun;
use App\Services\Quality\QualityDeskPage;
use App\Services\Quality\QualityReportCsv;
use App\Services\Quality\RecordFindingDecision;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Redirect;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

final class QualityController
{
    public function index(Request $request, QualityEvidence $evidence, QualityDeskPage $desk): Response
    {
        $catalogue = (new QualityEvidenceResource($evidence->catalogue()))->resolve($request);
        $run = QualityRun::latestCompleted();

        return Inertia::render(
            'Admin/Quality',
            (new QualityDeskResource([...$catalogue, ...$desk->read($run, $request->user()), ...$this->actions()]))->resolve($request),
        );
    }

    public function run(RunQualityChecksRequest $request, ComplianceRun $checks): RedirectResponse
    {
        $run = $checks->execute($request->user());

        return Redirect::route('quality.index')->with('status', "Checks run {$run->sequence} recorded.");
    }

    public function export(ExportQualityReportRequest $request, QualityReportCsv $report): StreamedResponse|RedirectResponse
    {
        $run = QualityRun::latestCompleted();

        if ($run === null) {
            return Redirect::route('quality.index')->with('status', 'Run the checks before exporting a report.');
        }

        return response()->streamDownload(
            $report->stream($request->user(), $run),
            "qa-compliance-run-{$run->sequence}.csv",
            ['Content-Type' => 'text/csv; charset=UTF-8', 'Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff'],
        );
    }

    public function decide(
        DecideQualityFindingRequest $request,
        QualityFinding $finding,
        RecordFindingDecision $decision,
    ): RedirectResponse {
        $moved = $decision->execute($request->user(), $finding, $request->reason());

        return Redirect::route('quality.index')->with('status', "Finding marked {$moved->state->label()}.");
    }

    /** @return array<string, mixed> */
    private function actions(): array
    {
        return [
            'actions' => [
                'run' => route('quality.run', absolute: false),
                'export' => route('quality.export', absolute: false),
                'structure' => Gate::allows('view-academic-core') ? route('admin.curriculum', absolute: false) : null,
            ],
        ];
    }
}
