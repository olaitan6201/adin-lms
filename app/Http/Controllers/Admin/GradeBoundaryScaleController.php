<?php

namespace App\Http\Controllers\Admin;

use App\Http\Requests\Admin\GradeBoundaryScaleRequest;
use App\Models\AcademicSession;
use App\Models\EntryCohort;
use App\Services\Assessment\GradeBoundaryScale;
use App\Services\Lecturer\GradeBandDisplay;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Serves and saves the A–F grade boundaries each admission set is graded on. A set is the academic
 * session learners were admitted into, so one scale covers every entry cohort inside it; a cohort
 * can carry its own override when it is deliberately graded differently.
 */
final class GradeBoundaryScaleController
{
    public function page(Request $request, GradeBoundaryScale $scale, GradeBandDisplay $display): Response
    {
        $sessions = AcademicSession::query()->orderByDesc('starts_on')->orderBy('label')->get(['id', 'label']);
        $selected = $sessions->firstWhere('id', (string) $request->query('session')) ?? $sessions->first();
        $cohorts = $selected === null ? collect() : $this->cohorts($selected, $scale);
        $selectedRow = $request->filled('cohort')
            ? $cohorts->first(fn (array $row): bool => $row['cohort']->id === (string) $request->query('cohort'))
            : null;
        $selectedCohort = $selectedRow['cohort'] ?? null;

        if ($selected === null) {
            $draft = ['version' => null, 'boundaries' => [], 'scope' => 'set'];
            $snapshot = $draft;
        } elseif ($selectedCohort !== null) {
            $draft = $scale->overrideDraft($selectedCohort, $selected);
            $snapshot = $scale->effective($selectedCohort, $selected);
        } else {
            $draft = $scale->setDraft($selected);
            $snapshot = $scale->setSnapshot($selected);
        }

        return Inertia::render('Admin/GradeBoundaries', [
            'sessions' => $sessions->map(fn (AcademicSession $session): array => [
                'id' => $session->id,
                'label' => $session->label,
            ])->all(),
            'selected' => $selected?->id,
            'cohorts' => $cohorts->map(fn (array $row): array => [
                'id' => $row['cohort']->id,
                'code' => $row['cohort']->code,
                'label' => $row['cohort']->label,
                'overridden' => $row['version'] !== null,
                'version' => $row['version'],
            ])->all(),
            'selectedCohort' => $selectedCohort === null ? null : [
                'id' => $selectedCohort->id,
                'code' => $selectedCohort->code,
                'label' => $selectedCohort->label,
            ],
            'boundaries' => $draft['boundaries'],
            'bands' => $display->rows($draft['boundaries']),
            'version' => $snapshot['version'],
            'scope' => $draft['scope'],
            'endpoint' => route('admin.grade-boundaries', absolute: false),
            'receipt' => session('grade_scale_receipt'),
        ]);
    }

    public function save(GradeBoundaryScaleRequest $request, GradeBoundaryScale $scale): RedirectResponse
    {
        $session = $request->academicSession();
        $cohort = $request->cohort();

        if ($request->removingOverride()) {
            $scale->removeOverride($request->user(), $cohort, $session);

            return to_route('admin.grade-boundaries', ['session' => $session->id])
                ->with('grade_scale_receipt', 'Grade boundaries for '.$cohort->label.' now follow the '.$session->label.' set scale.');
        }

        if ($cohort !== null) {
            $version = $scale->saveOverride($request->user(), $cohort, $session, $request->boundaries());

            return to_route('admin.grade-boundaries', ['session' => $session->id, 'cohort' => $cohort->id])
                ->with('grade_scale_receipt', 'Grade boundaries for '.$cohort->label.' saved as version '.$version->version.'.');
        }

        $version = $scale->saveSet($request->user(), $session, $request->boundaries());

        return to_route('admin.grade-boundaries', ['session' => $session->id])
            ->with('grade_scale_receipt', 'Grade boundaries for '.$session->label.' saved as version '.$version->version.'.');
    }

    /**
     * The entry cohorts admitted into a session, each with the override it currently carries.
     *
     * @return Collection<int, array{cohort: EntryCohort, version: ?int}>
     */
    private function cohorts(AcademicSession $session, GradeBoundaryScale $scale): Collection
    {
        $ids = DB::table('curriculum_adoption_decisions')
            ->where('academic_session_id', $session->id)
            ->whereNotNull('entry_cohort_id')
            ->distinct()
            ->pluck('entry_cohort_id');

        return EntryCohort::query()
            ->whereIn('id', $ids)
            ->orderBy('code')
            ->get(['id', 'code', 'label'])
            ->map(fn (EntryCohort $cohort): array => [
                'cohort' => $cohort,
                'version' => $scale->overrideSnapshot($cohort)['version'],
            ]);
    }
}
