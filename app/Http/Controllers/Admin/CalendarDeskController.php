<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\StoreCalendarEventRequest;
use App\Services\Admin\CalendarDeskPage;
use App\Services\Admin\RecordCalendarEvent;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

final class CalendarDeskController extends Controller
{
    /** The desk the admin rail links to; also the surface a recorded event returns to. */
    public function __invoke(Request $request, CalendarDeskPage $page): Response
    {
        return Inertia::render('Admin/Calendar', [
            ...$page->read($request->user()),
            'flash' => $request->session()->get('status'),
        ]);
    }

    /** Records an institutional date and returns to the desk that lists it. */
    public function store(StoreCalendarEventRequest $request, RecordCalendarEvent $recorder): RedirectResponse
    {
        $event = $recorder->record($request);

        return to_route('admin.calendar')->with('status', "Recorded {$event->title} on the institution calendar.");
    }
}
