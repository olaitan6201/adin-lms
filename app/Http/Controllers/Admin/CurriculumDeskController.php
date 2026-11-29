<?php

namespace App\Http\Controllers\Admin;

use Inertia\Inertia;
use Inertia\Response;

final class CurriculumDeskController
{
    public function index(): Response
    {
        return Inertia::render('Admin/Curriculum');
    }
}
