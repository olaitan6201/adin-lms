<?php

namespace App\Http\Controllers\Academics;

use App\Http\Resources\Academics\CurriculumCataloguePageResource;
use App\Models\Curriculum;
use App\Services\Academics\CurriculumCataloguePage;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class CurriculumCatalogueController
{
    public function index(
        Request $request,
        CurriculumCataloguePage $catalogue,
        ?Curriculum $version = null,
    ): Response {
        return Inertia::render(
            'Academics/Catalogue',
            CurriculumCataloguePageResource::make($catalogue->read($request->user(), $version))->resolve($request),
        );
    }
}
