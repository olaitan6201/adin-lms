<?php

namespace App\Http\Requests\Admin;

use App\Http\Requests\Assessment\CopyBankRequest;

/**
 * The officer desk's copy of a same-course bank, under the institution's examination gate. The copy's data
 * rules are {@see CopyBankRequest}'s, the same ones the lecturer desk is held to.
 */
final class CopyBankDeskRequest extends CopyBankRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('view-admin-assessments') === true;
    }
}
