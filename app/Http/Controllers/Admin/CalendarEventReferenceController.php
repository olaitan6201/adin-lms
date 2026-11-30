<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\Lookups\ReferenceOptions;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Course codes the calendar desk can attach an institutional date to.
 *
 * The desk records dates that belong to no other register, so the reference is chosen
 * from the catalogue rather than typed: the same query the option list answers is the
 * existence rule StoreCalendarEventRequest revalidates on submit.
 */
final class CalendarEventReferenceController extends Controller
{
    public function __invoke(Request $request, ReferenceOptions $options): JsonResponse
    {
        $request->validate(['q' => ['nullable', 'string', 'max:191']]);
        $query = trim((string) $request->input('q', ''));

        return response()
            ->json(['options' => mb_strlen($query) < 2 ? [] : $options->courseCodes($query)])
            ->header('Cache-Control', 'private, no-store');
    }
}
