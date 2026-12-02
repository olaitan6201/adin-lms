<?php

namespace App\Http\Controllers\Admin;

use App\Enums\PermissionCode;
use App\Http\Requests\Admin\DeliveryRegisterRequest;
use App\Models\Offering;
use App\Services\Academics\OfferingLifecycle;
use App\Services\Admin\DeliveryDeskPage;
use App\Services\Admin\DeliveryRegisterCsv;
use App\Services\Authority\ScopedAuthority;
use App\Services\Lookups\OfferingReference;
use App\Services\Lookups\ReferenceOptions;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as HttpResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * The delivery desk reads and the file endpoints beside them: the filtered offering register, the
 * scoped offering lookup, the whole-register CSV and the blank roster feed. The register narrowing is
 * validated by {@see DeliveryRegisterRequest()} so a filter can only ever name a reference this
 * institution has; authority lives in the route gate, OfferingPolicy and the lifecycle service.
 */
final class DeliveryDeskController
{
    public function index(DeliveryRegisterRequest $request, DeliveryDeskPage $page): Response
    {
        return Inertia::render('Admin/Delivery', $page->read(
            $request,
            $this->selected($request),
            $request->registerPage(),
            $request->registerFilters(),
        ));
    }

    public function offerings(Request $request, ReferenceOptions $options): JsonResponse
    {
        return $this->options($request, fn (string $query): array => $options->offerings($query));
    }

    /**
     * The whole register the operator is looking at, across every page, for the filters the desk is
     * narrowed to. A page-scoped download would quietly hand over a fifth of the table.
     */
    public function export(DeliveryRegisterRequest $request, DeliveryRegisterCsv $csv): StreamedResponse
    {
        return $csv->download($request->registerFilters());
    }

    /** The blank feed the roster import parses, handed out so a registrar never retypes the columns. */
    public function template(DeliveryRegisterCsv $csv): HttpResponse
    {
        return response($csv->template(), 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="registrar-roster-feed.csv"',
        ]);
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
