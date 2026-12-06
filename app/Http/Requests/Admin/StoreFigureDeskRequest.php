<?php

namespace App\Http\Requests\Admin;

use App\Http\Requests\Assessment\UploadFigureRequest;

/**
 * Attaching a figure from the officer desk. The same examination permission that opens the desk opens its
 * uploads; the route group already gated it and this restates it, as the desk's question writes do.
 */
final class StoreFigureDeskRequest extends UploadFigureRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('view-admin-assessments') === true;
    }
}
