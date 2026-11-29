<?php

namespace App\Http\Controllers\Admin;

use Inertia\Inertia;
use Inertia\Response;

final class ContentDeskController
{
    public function index(): Response
    {
        return Inertia::render('Admin/Content');
    }
}
