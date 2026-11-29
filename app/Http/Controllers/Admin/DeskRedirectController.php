<?php

namespace App\Http\Controllers\Admin;

use Illuminate\Http\RedirectResponse;

/**
 * Reporting, institutional governance and notification preferences each already
 * have one desk; these admin URLs forward to it instead of repeating the screen.
 */
final class DeskRedirectController
{
    public function reports(): RedirectResponse
    {
        return redirect()->route('insights.reports');
    }

    public function administration(): RedirectResponse
    {
        return redirect()->route('operations.index');
    }

    public function notifications(): RedirectResponse
    {
        return redirect()->route('community.notifications.settings');
    }
}
