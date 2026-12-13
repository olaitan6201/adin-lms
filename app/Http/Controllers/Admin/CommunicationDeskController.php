<?php

namespace App\Http\Controllers\Admin;

use App\Http\Requests\Admin\StoreInstitutionAnnouncementRequest;
use App\Services\Admin\CommunicationDeskPage;
use App\Services\Community\InstitutionAnnouncements;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

final class CommunicationDeskController
{
    public function index(CommunicationDeskPage $page, Request $request): Response
    {
        return Inertia::render('Admin/Communication', [
            ...$page->read($request->user()),
            'store' => route('admin.communication.store', absolute: false),
        ]);
    }

    public function store(
        StoreInstitutionAnnouncementRequest $request,
        InstitutionAnnouncements $announcements,
    ): RedirectResponse {
        $announcements->publish($request->user(), $request->title(), $request->body());

        return to_route('admin.communication');
    }
}
