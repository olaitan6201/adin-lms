<?php

namespace App\Http\Controllers\Admin;

use Illuminate\Http\RedirectResponse;

final class CurriculumDeskController
{
    /** Course revisions, pathway versions and outcome mapping all live in the academic core register. */
    public function __invoke(): RedirectResponse
    {
        return redirect()->route('admin.academic-core');
    }
}
