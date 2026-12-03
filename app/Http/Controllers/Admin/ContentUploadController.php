<?php

namespace App\Http\Controllers\Admin;

use App\Http\Requests\Admin\UploadAllowListRequest;
use App\Services\Learning\ContentUploadLedger;
use App\Services\Learning\UploadAllowList;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Serves and saves the institution upload allow-list enforced by UploadAllowList before any
 * resource file is written to private storage. Reads return the saved configuration plus the
 * recent server-side rejections; the write is audited by the service.
 */
final class ContentUploadController
{
    public function __construct(private readonly UploadAllowList $allowList) {}

    public function page(): Response
    {
        return Inertia::render('Admin/UploadPolicy', [
            'endpoint' => route('admin.content.upload', absolute: false),
            'content_receipt' => session('content_receipt'),
        ]);
    }

    public function show(ContentUploadLedger $ledger): JsonResponse
    {
        return response()->json([
            'groups' => $this->allowList->rows(),
            'allowed' => $this->allowList->allowed(),
            'sizeLimitMib' => UploadAllowList::MAX_SIZE_MIB,
            'rejections' => $ledger->recent(),
        ])->header('Cache-Control', 'private, no-store');
    }

    public function save(UploadAllowListRequest $request): RedirectResponse
    {
        $this->allowList->save($request->user(), $request->groups());

        return back()->with('content_receipt', 'Upload allow-list saved.');
    }
}
