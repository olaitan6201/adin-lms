<?php

namespace App\Http\Requests\Admin;

use App\Models\QualityRun;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Authorises an institution-wide compliance run. The desk takes no scope from the request: the
 * run always covers the published catalogue so the recorded ledger cannot be narrowed by input.
 */
final class RunQualityChecksRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('run', QualityRun::class) === true;
    }

    /**
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return [];
    }
}
