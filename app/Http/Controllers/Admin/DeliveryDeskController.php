<?php

namespace App\Http\Controllers\Admin;

use App\Enums\PermissionCode;
use App\Models\Offering;
use App\Services\Academics\OfferingLifecycle;
use App\Services\Admin\DeliveryDeskPage;
use App\Services\Authority\ScopedAuthority;
use App\Services\Lookups\OfferingReference;
use App\Services\Lookups\ReferenceOptions;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

final class DeliveryDeskController
{
    public function index(Request $request, DeliveryDeskPage $page): Response
    {
        return Inertia::render('Admin/Delivery', $page->read($request->user(), $this->selected($request)));
    }

    public function offerings(Request $request, ReferenceOptions $options): JsonResponse
    {
        return $this->options($request, fn (string $query): array => $options->offerings($query));
    }

    public function unpublish(
        Request $request,
        Offering $offering,
        ScopedAuthority $authority,
        OfferingLifecycle $lifecycle,
    ): RedirectResponse {
        abort_unless($authority->institutionAllows($request->user(), PermissionCode::OfferingsManage), 403);
        $lifecycle->change($offering, 'unpublish', [], $request->user());

        return to_route('admin.delivery');
    }

    /** The operator picks from the scoped lookup; the server revalidates the reference it supplied. */
    private function selected(Request $request): ?Offering
    {
        return OfferingReference::fromRequest($request);
    }

    /** @param  callable(string): array<int, array<string, mixed>>  $lookup
     */
    private function options(Request $request, callable $lookup): JsonResponse
    {
        $request->validate(['q' => ['nullable', 'string', 'max:191']]);
        $query = trim((string) $request->input('q', ''));

        return response()
            ->json(['options' => mb_strlen($query) < 2 ? [] : $lookup($query)])
            ->header('Cache-Control', 'private, no-store');
    }
}
