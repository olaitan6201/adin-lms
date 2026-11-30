<?php

namespace App\Http\Controllers\Learning;

use App\Http\Requests\Learning\CheckInRequest;
use App\Models\ClassSession;
use App\Policies\StudentPolicy;
use App\Services\Learning\CheckInDeskPage;
use App\Services\Learning\ClassCheckIn;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

final class CheckInController
{
    public function __construct(
        private CheckInDeskPage $desk,
        private ClassCheckIn $checkIn,
    ) {}

    public function index(Request $request, StudentPolicy $policy): Response
    {
        abort_unless($policy->learner($request->user()), 403);

        return Inertia::render('Learning/CheckIn', [
            'store' => route('student.check-in.store', [], false),
            ...$this->desk->read($request->user()),
            'flash' => $request->session()->get('status'),
        ]);
    }

    public function store(CheckInRequest $request): RedirectResponse
    {
        $session = $this->checkIn->redeem($request->user(), $request->code());

        return to_route('student.check-in.index')->with('status', $this->receipt($session));
    }

    private function receipt(ClassSession $session): string
    {
        $starts = $session->starts_at->timezone(config('app.timezone'))->format('H:i');

        return "You are marked present for {$session->title}, which started at {$starts}.";
    }
}
