<?php

namespace App\Http\Controllers\Booking;

use App\Http\Controllers\Controller;
use App\Services\Booking\BookingLookup;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * The courses a lecturer may scope an offered time to: only the ones they teach. The picker cannot name a
 * course outside the lecturer's register, and the publisher revalidates the chosen offering on submit.
 */
final class AvailabilityLookupController extends Controller
{
    public function __invoke(Request $request, BookingLookup $lookup): JsonResponse
    {
        $request->validate(['q' => ['nullable', 'string', 'max:191']]);
        $options = $lookup->courses($request->user(), trim((string) $request->input('q', '')));

        return response()->json(['options' => $options])
            ->header('Cache-Control', 'private, no-store');
    }
}
