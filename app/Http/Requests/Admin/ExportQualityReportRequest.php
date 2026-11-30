<?php

namespace App\Http\Requests\Admin;

use App\Models\QualityRun;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Authorises the CSV download of a recorded compliance run. The report is taken from the stored
 * ledger only, so the request carries no selector that could widen it toward results data.
 */
final class ExportQualityReportRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('export', QualityRun::class) === true;
    }

    /**
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return [];
    }
}
