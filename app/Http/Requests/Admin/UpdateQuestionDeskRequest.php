<?php

namespace App\Http\Requests\Admin;

use App\Http\Requests\Assessment\SaveQuestionRequest;

/**
 * Revising a banked question from the officer desk. The payload names no bank and no topic, because a
 * revision stays in the bank it was authored in.
 */
final class UpdateQuestionDeskRequest extends SaveQuestionRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('view-admin-assessments') === true;
    }
}
