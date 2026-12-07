<?php

namespace App\Http\Responses;

use App\Services\Identity\WorkspaceLanding;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

final class PortalAccessError
{
    public function __invoke(Response $original, Throwable $exception, Request $request): Response
    {
        $status = $original->getStatusCode();
        if (! in_array($status, [403, 404], true) || ! $request->hasSession()) {
            return $original;
        }

        // Machine consumers and provider callbacks keep their own response contract.
        $isVisit = $request->headers->has('X-Inertia');
        $isPage = $request->isMethod('GET')
            && in_array('text/html', $request->getAcceptableContentTypes(), true)
            && ! $request->expectsJson();
        if (! $isVisit && ! $isPage) {
            return $original;
        }

        $response = Inertia::render('Errors/AccessError', [
            'status' => $status,
            'returnTo' => $request->user()
                ? route(app(WorkspaceLanding::class)->routeName($request->user()), absolute: false)
                : route('home', absolute: false),
        ])->toResponse($request);
        $response->setStatusCode($status);
        $response->headers->set('Cache-Control', 'private, no-store');

        return $response;
    }
}
