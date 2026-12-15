<?php

namespace App\Http\Controllers\Learning;

use App\Http\Requests\Learning\ClassRequest;
use App\Models\ClassSession;
use App\Models\Offering;
use App\Policies\LearningPolicy;
use App\Services\Learning\ClassroomWorkspace;
use App\Services\Learning\ClassSessionWriter;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

final class ClassroomController
{
    public function index(
        Request $request,
        Offering $offering,
        LearningPolicy $policy,
        ClassroomWorkspace $workspace,
    ): Response {
        $staff = $policy->audience($request->user(), $offering);

        return Inertia::render(
            'Learning/Classroom',
            $workspace->props($offering, $request->user(), $staff),
        );
    }

    public function save(
        ClassRequest $request,
        Offering $offering,
        ClassSessionWriter $writer,
        ?ClassSession $session = null,
    ): RedirectResponse {
        $writer->save($offering, $request->validated(), $session, $request->user());

        return to_route('learning.classes', $offering);
    }
}
