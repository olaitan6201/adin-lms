<?php

namespace App\Http\Controllers\Booking;

use App\Http\Controllers\Controller;
use App\Services\Booking\BookingLookup;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * The lecturers a learner may ask for a time: those who teach them and still have an open seat somewhere on
 * the board. A name that has nothing to offer is left out rather than answered with an empty board.
 */
final class BookingLookupController extends Controller
{
    public function __invoke(Request $request, BookingLookup $lookup): JsonResponse
    {
        $request->validate(['q' => ['nullable', 'string', 'max:191']]);
        $options = $lookup->lecturers($request->user(), trim((string) $request->input('q', '')));

        return response()->json(['options' => $options])
            ->header('Cache-Control', 'private, no-store');
    }
}
