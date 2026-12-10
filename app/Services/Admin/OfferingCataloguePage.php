<?php

namespace App\Services\Admin;

use App\Models\User;
use Illuminate\Http\Request;

/**
 * The staff course catalogue payload: the same authorised offering rows, facet narrowing and page window the
 * delivery desk reads, with none of its writes. Every row link is dropped unless the viewer can actually
 * open the desk it names, so the catalogue never hands a reader a destination that answers 403.
 *
 * The rows, the cards and the page links come from {@see OfferingRegisterView()} targeted at the catalogue
 * URL, so a browse narrowed on the catalogue stays on the catalogue instead of landing back on the desk
 * that serves the writes.
 */
final class OfferingCataloguePage
{
    /** The row destinations that belong to the delivery desk: its publication pair, allocation and classroom. */
    private const DELIVERY_LINKS = ['publish', 'unpublish', 'allocation', 'classroom'];

    /** The row destinations that belong to a content desk rather than to delivery. */
    private const CONTENT_LINKS = ['content', 'overview'];

    public function __construct(private OfferingRegisterView $register) {}

    /**
     * @param  array<string, string>  $filters  the register facets the request applied, blanks dropped
     * @return array<string, mixed>
     */
    public function read(Request $request, User $user, int $page = 1, array $filters = []): array
    {
        $register = $this->register->read($request, 'admin.courses', $page, $filters, ['offering']);
        $refused = $this->refused($user);
        $register['offerings'] = array_map(
            fn (array $row): array => array_diff_key($row, $refused),
            $register['offerings'],
        );

        return $register + [
            'choices' => $this->register->choices(),
            'routes' => [
                'page' => route('admin.courses', absolute: false),
                'lecturers' => $this->lecturers($user),
            ],
        ];
    }

    /**
     * The row keys to cut from every row: the destinations this viewer would be refused. Built once per
     * read because the register may hold a full page of rows.
     *
     * @return array<string, int>
     */
    private function refused(User $user): array
    {
        $links = $user->can('manage-delivery-links') ? [] : self::DELIVERY_LINKS;

        if (! $user->can('view-admin-content')) {
            $links = [...$links, ...self::CONTENT_LINKS];
        }

        return array_flip($links);
    }

    /**
     * The scoped lecturer lookup behind the lead-instructor facet. It is a delivery-desk endpoint, so a
     * catalogue reader without that desk is given no lookup and the facet is left out of the filter row
     * rather than rendered against an endpoint that would answer 403.
     */
    private function lecturers(User $user): ?string
    {
        return $user->can('manage-delivery-links')
            ? route('admin.delivery.lecturers', absolute: false)
            : null;
    }
}
