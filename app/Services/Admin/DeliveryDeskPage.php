<?php

namespace App\Services\Admin;

use App\Models\Lecturer;
use App\Models\Offering;
use App\Services\Academics\OfferingIntake;
use App\Services\Academics\OfferingIntakeOptions;
use Illuminate\Http\Request;

/**
 * Admin course delivery desk payload: the filtered offering register, the pipeline counts and the
 * roster for the offering the operator picked from the server lookup. The receipt is the outcome of
 * the last intake write, the transfer endpoints are the register download and the roster feed the desk
 * accepts, and the intake choices travel with the page so the hand-intake panel never depends on a
 * second request to answer.
 *
 * The register is paged, so every facet is applied by the server too: a card or a filter always means
 * the whole matching register and never only the rows of the page being looked at. The links for the
 * cards, the neighbouring pages and the download are built here from the validated facets because
 * Laravel owns navigation, which keeps the desk free of URL assembly.
 */
final class DeliveryDeskPage
{
    public function __construct(
        private DeliveryOfferingRows $rows,
        private DeliveryRoster $roster,
        private OfferingIntakeOptions $intake,
        private AllocationRequestQueue $allocationRequests,
    ) {}

    /**
     * @param  array<string, string>  $filters  the register facets the request applied, blanks dropped
     * @return array<string, mixed>
     */
    public function read(
        Request $request,
        ?Offering $selected = null,
        int $page = 1,
        array $filters = [],
    ): array {
        $register = $this->rows->rows($filters, $page);
        $choices = [
            'terms' => $this->intake->terms(),
            'modes' => OfferingIntake::modes(),
            'sections' => OfferingIntake::sections(),
        ];

        return [
            'pipeline' => $this->stages($request, $filters),
            'offerings' => $register['rows'],
            'total' => $register['total'],
            'state' => $filters['state'] ?? null,
            'filters' => $this->echo($filters, $choices),
            'pagination' => [
                'previous' => $this->pageUrl($request, $filters, $register['previous']),
                'next' => $this->pageUrl($request, $filters, $register['next']),
                'current' => $register['current'],
                'last' => $register['last'],
                'from' => $register['from'],
                'to' => $register['to'],
            ],
            'roster' => $selected === null ? null : $this->roster->read($selected),
            'allocationRequests' => $this->allocationRequests->latest(),
            'receipt' => session('delivery_receipt'),
            'transfer' => [
                'export' => route('admin.delivery.export', $this->facets($filters), absolute: false),
                'template' => route('admin.delivery.roster.template', absolute: false),
            ],
            'choices' => $choices,
            'routes' => [
                'page' => route('admin.delivery', absolute: false),
                'offerings' => route('admin.delivery.offerings', absolute: false),
                'courses' => route('admin.delivery.intake.courses', absolute: false),
                'lecturers' => route('admin.delivery.lecturers', absolute: false),
                'intake' => route('admin.delivery.intake', absolute: false),
                'roster' => route('admin.delivery.roster', absolute: false),
            ],
        ];
    }

    /**
     * What the filter row shows back: the applied values plus the names the desk cannot read off a
     * uuid, so a narrowed register still explains itself after a reload or a shared link.
     *
     * @param  array<string, string>  $filters
     * @param  array<string, mixed>  $choices
     * @return array<string, string|null>
     */
    private function echo(array $filters, array $choices): array
    {
        $lead = $filters['lead'] ?? null;

        return [
            ...array_fill_keys(DeliveryRegisterQuery::FACETS, null),
            ...$filters,
            'termLabel' => $this->choiceLabel($choices['terms'], $filters['term'] ?? null),
            'leadLabel' => $lead === null ? null : Lecturer::with('user:id,full_name')->find($lead)?->user?->full_name,
        ];
    }

    /** @param list<array{value: string, label: string}> $options */
    private function choiceLabel(array $options, ?string $value): ?string
    {
        foreach ($options as $option) {
            if ($value !== null && $option['value'] === $value) {
                return $option['label'];
            }
        }

        return null;
    }

    /**
     * Each pipeline card links to the register narrowed to its state with the other facets kept, or
     * back past that state when the card is the one already applied, so it reads as a toggle.
     *
     * @param  array<string, string>  $filters
     * @return list<array<string, mixed>>
     */
    private function stages(Request $request, array $filters): array
    {
        return array_map(
            function (array $stage) use ($request, $filters): array {
                $applied = ($filters['state'] ?? null) === $stage['state'];
                $narrowing = $this->facets($filters);
                unset($narrowing['state']);

                if (! $applied) {
                    $narrowing['state'] = $stage['state'];
                }

                return $stage + [
                    'active' => $applied,
                    'href' => $this->registerUrl($request, $narrowing),
                ];
            },
            $this->rows->pipeline($filters),
        );
    }

    /** @param array<string, string> $filters */
    private function pageUrl(Request $request, array $filters, ?int $page): ?string
    {
        return $page === null ? null : $this->registerUrl($request, $filters, $page);
    }

    /**
     * @param  array<string, string>  $filters
     * @return array<string, string>
     */
    private function facets(array $filters): array
    {
        return array_intersect_key($filters, array_flip(DeliveryRegisterQuery::FACETS));
    }

    /**
     * The desk URL for one narrowing. Facets not in play are dropped rather than carried as blanks, and
     * the picked offering stays in the query so a filter row cannot close the roster it is showing.
     *
     * @param  array<string, string>  $filters
     */
    private function registerUrl(Request $request, array $filters, ?int $page = null): string
    {
        $query = array_filter(
            array_diff_key($request->query(), array_flip([...DeliveryRegisterQuery::FACETS, 'offering_page'])),
            fn (mixed $value): bool => $value !== '' && $value !== null,
        );

        foreach ($filters as $facet => $value) {
            $query[$facet] = $value;
        }

        if ($page !== null) {
            $query['offering_page'] = (string) $page;
        }

        return route('admin.delivery', $query, absolute: false);
    }
}
