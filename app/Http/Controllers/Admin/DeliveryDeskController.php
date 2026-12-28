<?php

namespace App\Http\Controllers\Admin;

use App\Enums\PermissionCode;
use App\Http\Requests\Admin\DeliveryRegisterRequest;
use App\Http\Requests\Admin\PrepareOfferingRequest;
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
 * The delivery desk reads and the writes beside them: the filtered offering register, the scoped
 * offering lookup, the whole-register CSV, the roster feed sheet and the publication pair that decides
 * whether students can reach an offering. The register narrowing is validated by
 * {@see DeliveryRegisterRequest()} so a filter can only ever name a reference this institution has;
 * authority lives in the route gate, OfferingPolicy and the lifecycle service.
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

    /**
     * The roster feed sheet for the offering the modal has picked: the columns the import parses and
     * the enrolments that offering already holds. With no offering picked yet it is the bare header,
     * so the sheet always matches what {@see ImportDeliveryRosterRequest()} accepts.
     */
    public function template(Request $request, DeliveryRegisterCsv $csv): HttpResponse
    {
        return response($csv->template($this->selected($request)), 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="registrar-roster-feed.csv"',
        ]);
    }

    /**
     * Releases the offering to its students. The lifecycle refuses it until the record is complete and
     * taught, and the desk reports the outcome from the receipt this write flashes rather than from an
     * optimistic client message.
     */
    public function prepare(
        PrepareOfferingRequest $request,
        Offering $offering,
        ScopedAuthority $authority,
        OfferingLifecycle $lifecycle,
    ): RedirectResponse {
        abort_unless($authority->institutionAllows($request->user(), PermissionCode::OfferingsManage), 403);
        $lifecycle->change($offering, 'prepare', $request->validated(), $request->user());
        $reference = $offering->external_offering_id ?? 'This offering';

        return to_route('admin.delivery')->with(
            'delivery_receipt',
            $reference.' academic details were saved.',
        );
    }

    public function publish(
        Request $request,
        Offering $offering,
        ScopedAuthority $authority,
        OfferingLifecycle $lifecycle,
    ): RedirectResponse {
        return $this->transition($request, $offering, $authority, $lifecycle, 'publish');
    }

    public function archive(
        Request $request,
        Offering $offering,
        ScopedAuthority $authority,
        OfferingLifecycle $lifecycle,
    ): RedirectResponse {
        return $this->transition($request, $offering, $authority, $lifecycle, 'archive');
    }

    public function unpublish(
        Request $request,
        Offering $offering,
        ScopedAuthority $authority,
        OfferingLifecycle $lifecycle,
    ): RedirectResponse {
        return $this->transition($request, $offering, $authority, $lifecycle, 'unpublish');
    }

    /** Both directions of one decision, so neither can be made without the same authority and receipt. */
    private function transition(
        Request $request,
        Offering $offering,
        ScopedAuthority $authority,
        OfferingLifecycle $lifecycle,
        string $action,
    ): RedirectResponse {
        abort_unless($authority->institutionAllows($request->user(), PermissionCode::OfferingsManage), 403);
        $lifecycle->change($offering, $action, [], $request->user());
        $reference = $offering->external_offering_id ?? 'This offering';

        return to_route('admin.delivery')->with(
            'delivery_receipt',
            match ($action) {
                'publish' => $reference.' is published. Enrolled students can reach it now.',
                'archive' => $reference.' is archived. Enrolments, submissions and results are kept.',
                default => $reference.' is unpublished. Enrolments, submissions and results are kept.',
            },
        );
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
