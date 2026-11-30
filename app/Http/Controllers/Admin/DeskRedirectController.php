<?php

namespace App\Http\Controllers\Admin;

use Illuminate\Http\RedirectResponse;

/**
 * Reporting already has a desk under another owner; this admin URL forwards to it
 * instead of repeating the screen.
 */
final class DeskRedirectController
{
    public function reports(): RedirectResponse
    {
        return redirect()->route('insights.reports');
    }
}
