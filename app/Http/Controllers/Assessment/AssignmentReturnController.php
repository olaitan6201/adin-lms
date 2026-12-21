<?php

namespace App\Http\Controllers\Assessment;

use App\Http\Requests\Assessment\SubmissionReturnRequest;
use App\Models\SubmissionVersion;
use App\Services\Assessment\ReturnSubmissionMark;
use Illuminate\Http\RedirectResponse;

class AssignmentReturnController
{
    public function __invoke(
        SubmissionReturnRequest $request,
        SubmissionVersion $version,
        ReturnSubmissionMark $action,
    ): RedirectResponse {
        $action->run($version, $request->user(), $request->file('script'));

        return back();
    }
}
