<?php

namespace App\Http\Requests\Lecturer;

use App\Enums\AccountStatus;
use App\Models\TeachingAllocation;
use App\Models\User;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;

final class RequestAllocationRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();

        return $user instanceof User && $user->status === AccountStatus::Active && $user->lecturer !== null;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'offering_id' => ['required', 'uuid', 'exists:offerings,id'],
            'note' => ['nullable', 'string', 'max:500'],
        ];
    }

    /** An allocation the lecturer already holds needs no request. */
    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            $lecturer = $this->user()?->lecturer;
            $allocated = $lecturer !== null && TeachingAllocation::query()
                ->where('lecturer_id', $lecturer->id)
                ->where('offering_id', $this->input('offering_id'))
                ->exists();

            if ($allocated) {
                $validator->errors()->add('offering_id', 'You already teach this offering.');
            }
        }];
    }

    public function offeringId(): string
    {
        return (string) $this->validated('offering_id');
    }

    public function note(): ?string
    {
        $note = trim((string) ($this->validated('note') ?? ''));

        return $note === '' ? null : $note;
    }
}
