<?php

namespace App\Http\Controllers\Admin;

use App\Services\Admin\CalendarDeskPage;
use Inertia\Inertia;
use Inertia\Response;

final class CalendarDeskController
{
    public function __invoke(CalendarDeskPage $page): Response
    {
        return Inertia::render('Admin/Calendar', $page->read());
    }
}
