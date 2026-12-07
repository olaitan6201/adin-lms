<?php

namespace App\Http\Requests\Lecturer;

use App\Models\Examination;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Asking a previous sitting for the timing and shuffle choices it was scheduled with. Only the two
 * records are named: the configuration is read back for the new item, and the previous paper, its slots
 * and any attempt data are never part of the answer.
 */
final class CopyLecturerExaminationConfigRequest extends FormRequest
{
    private ?Examination $previous = null;

    public function authorize(): bool
    {
        return $this->user()?->lecturer !== null;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'from_exam' => ['required', 'uuid', 'exists:examinations,id'],
            'item' => ['required', 'uuid', 'exists:assessment_items,id'],
        ];
    }

    /** The sitting being reused; the `exists` rule proved it resolves. */
    public function previous(): Examination
    {
        return $this->previous ??= Examination::query()->findOrFail((string) $this->input('from_exam'));
    }

    /** The unscheduled examination item the configuration is offered for. */
    public function itemId(): string
    {
        return (string) $this->validated('item');
    }
}
