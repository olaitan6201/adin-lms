<?php

namespace App\Http\Controllers\Admin;

use App\Http\Requests\Admin\CopyOfferingStructureRequest;
use App\Http\Requests\Admin\ImportDeliveryRosterRequest;
use App\Http\Requests\Admin\StoreOfferingRequest;
use App\Models\Offering;
use App\Services\Academics\DeliveryRosterImport;
use App\Services\Academics\DeliveryStructureCopy;
use App\Services\Academics\OfferingIntake;
use App\Services\Academics\OfferingIntakeOptions;
use App\Services\Lookups\ReferenceOptions;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Hand intake for the delivery desk: register an offering by hand, copy a timetable and module
 * skeleton, replay a roster feed, and serve the lookups those forms choose from. Validation and
 * authority live in the form requests, the writes in the domain services, and every outcome is
 * audited there.
 */
final class DeliveryIntakeController
{
    /** Select lists the intake panel needs: the terms a section may be timed to and the admissible modes. */
    public function options(OfferingIntakeOptions $options): JsonResponse
    {
        return response()->json([
            'terms' => $options->terms(),
            'modes' => OfferingIntake::modes(),
        ])->header('Cache-Control', 'private, no-store');
    }

    /** Scoped curriculum course lookup: approved titles only, never a typed identifier. */
    public function courses(Request $request, OfferingIntakeOptions $options): JsonResponse
    {
        $request->validate(['q' => ['nullable', 'string', 'max:191']]);
        $query = trim((string) $request->input('q', ''));

        return response()
            ->json(['options' => mb_strlen($query) < 2 ? [] : $options->courses($query)])
            ->header('Cache-Control', 'private, no-store');
    }

    /** Scoped copy-source lookup: another term of the same course, chosen rather than typed. */
    public function copySources(Request $request, Offering $offering, ReferenceOptions $options): JsonResponse
    {
        $request->validate(['q' => ['nullable', 'string', 'max:191']]);
        $query = trim((string) $request->input('q', ''));

        return response()
            ->json(['options' => mb_strlen($query) < 2 ? [] : $options->copySources($offering, $query)])
            ->header('Cache-Control', 'private, no-store');
    }

    public function store(StoreOfferingRequest $request, OfferingIntake $intake): RedirectResponse
    {
        $offering = $intake->register($request);

        return to_route('admin.delivery')->with('delivery_receipt', $offering->external_offering_id.' is registered as a draft offering.');
    }

    public function copyStructure(
        CopyOfferingStructureRequest $request,
        Offering $offering,
        DeliveryStructureCopy $copy,
    ): RedirectResponse {
        $source = $request->source();
        $clone = $copy->copy($request, $offering, $source);

        return to_route('admin.delivery')->with('delivery_receipt', $clone->external_offering_id.' was prepared with a copy of '.$source->external_offering_id.'.');
    }

    public function roster(ImportDeliveryRosterRequest $request, DeliveryRosterImport $import): RedirectResponse
    {
        $changed = $import->run($request->feedFile(), $request->user());

        return to_route('admin.delivery')->with(
            'delivery_receipt',
            $changed === 0 ? 'The feed was replayed and nothing changed.' : $changed.' enrolment records were reconciled.',
        );
    }
}
