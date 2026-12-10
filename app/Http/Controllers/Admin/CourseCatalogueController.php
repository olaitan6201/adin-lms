<?php

namespace App\Http\Controllers\Admin;

use App\Http\Requests\Admin\OfferingCatalogueRequest;
use App\Services\Admin\OfferingCataloguePage;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The staff course catalogue: a read-only browse of the institution's offerings, built from the same
 * authorised register rows the delivery desks read. The narrowing is validated by
 * {@see OfferingCatalogueRequest()} so a filter can only ever name a reference this institution has, and
 * the page service cuts every row link the viewer would be refused. Nothing here writes, so the desk
 * gate is the institutional-record read rather than the delivery write.
 */
final class CourseCatalogueController
{
    public function __invoke(OfferingCatalogueRequest $request, OfferingCataloguePage $page): Response
    {
        return Inertia::render('Admin/Courses', $page->read(
            $request,
            $request->user(),
            $request->registerPage(),
            $request->registerFilters(),
        ));
    }
}
