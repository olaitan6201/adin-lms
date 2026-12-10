<?php

namespace App\Services\Admin;

use App\Models\Lecturer;
use App\Services\Academics\OfferingIntake;
use App\Services\Academics\OfferingIntakeOptions;
use Illuminate\Http\Request;

/**
 * The offering register mechanics both desks read: one page of authorised rows, the pipeline counts and the
 * links for the cards and the neighbouring pages, all rebuilt from the validated facets and aimed at
 * whichever desk is reading. Laravel owns navigation, so a register never assembles its own URLs, and the
 * same narrowing cannot read one way on the delivery desk and another way on the catalogue.
 *
 * The register is paged, so every facet is applied by the server too: a card or a filter always means the
 * whole matching register and never only the rows of the page being looked at.
 */
final class OfferingRegisterView
{
    /** Query keys a register owns, which its own links drop so a narrowing cannot inherit a stale window. */
    private const LOCAL_KEYS = [...DeliveryRegisterQuery::FACETS, 'offering_page'];

    public function __construct(
        private DeliveryOfferingRows $rows,
        private OfferingIntakeOptions $intake,
    ) {}

    /**
     * @param  array<string, string>  $filters  the register facets the request applied, blanks dropped
     * @param  list<string>  $local  extra keys this desk keeps out of its links, such as a picked offering
     * @return array{pipeline: list<array<string, mixed>>, offerings: list<array<string, mixed>>, total: int, state: string|null, filters: array<string, string|null>, pagination: array<string, mixed>}
     */
    public function read(Request $request, string $route, int $page, array $filters, array $local = []): array
    {
        $register = $this->rows->rows($filters, $page);
        $choices = $this->choices();

        return [
            'pipeline' => $this->stages($request, $route, $filters, $local),
            'offerings' => $register['rows'],
            'total' => $register['total'],
            'state' => $filters['state'] ?? null,
            'filters' => $this->echo($filters, $choices),
            'pagination' => [
                'previous' => $this->pageUrl($request, $route, $filters, $register['previous'], $local),
                'next' => $this->pageUrl($request, $route, $filters, $register['next'], $local),
                'current' => $register['current'],
                'last' => $register['last'],
                'from' => $register['from'],
                'to' => $register['to'],
            ],
        ];
    }

    /**
     * The closed institutional choice lists a filter row offers, served with the page so a register never
     * asks a person to type a term, a section or a mode from memory.
     *
     * @return array{terms: list<array<string, mixed>>, modes: list<string>, sections: list<string>}
     */
    public function choices(): array
    {
        return [
            'terms' => $this->intake->terms(),
            'modes' => OfferingIntake::modes(),
            'sections' => OfferingIntake::sections(),
        ];
    }

    /**
     * The facet narrowing on its own, which is what a register download is asked to cover.
     *
     * @param  array<string, string>  $filters
     * @return array<string, string>
     */
    public function facets(array $filters): array
    {
        return array_intersect_key($filters, array_flip(DeliveryRegisterQuery::FACETS));
    }

    /**
     * What the filter row shows back: the applied values plus the names a register cannot read off a uuid,
     * so a narrowed table still explains itself after a reload or a shared link.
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
     * Each pipeline card links to the register narrowed to its state with the other facets kept, or back
     * past that state when the card is the one already applied, so it reads as a toggle. The card narrows
     * the table and writes nothing.
     *
     * @param  array<string, string>  $filters
     * @param  list<string>  $local
     * @return list<array<string, mixed>>
     */
    private function stages(Request $request, string $route, array $filters, array $local): array
    {
        return array_map(
            function (array $stage) use ($request, $route, $filters, $local): array {
                $applied = ($filters['state'] ?? null) === $stage['state'];
                $narrowing = $this->facets($filters);
                unset($narrowing['state']);

                if (! $applied) {
                    $narrowing['state'] = $stage['state'];
                }

                return $stage + [
                    'active' => $applied,
                    'href' => $this->registerUrl($request, $route, $narrowing, null, $local),
                ];
            },
            $this->rows->pipeline($filters),
        );
    }

    /** @param array<string, string> $filters */
    private function pageUrl(Request $request, string $route, array $filters, ?int $page, array $local): ?string
    {
        return $page === null ? null : $this->registerUrl($request, $route, $filters, $page, $local);
    }

    /**
     * The desk URL for one narrowing. Facets not in play are dropped rather than carried as blanks, and a
     * key the desk owns is dropped with them, so a shared page link reloads the rows it was handed.
     *
     * @param  array<string, string>  $narrowing
     * @param  list<string>  $local
     */
    private function registerUrl(Request $request, string $route, array $narrowing, ?int $page, array $local): string
    {
        $query = array_filter(
            array_diff_key($request->query(), array_flip([...self::LOCAL_KEYS, ...$local])),
            fn (mixed $value): bool => $value !== '' && $value !== null,
        );

        foreach ($narrowing as $facet => $value) {
            $query[$facet] = $value;
        }

        if ($page !== null) {
            $query['offering_page'] = (string) $page;
        }

        return route($route, $query, absolute: false);
    }
}
