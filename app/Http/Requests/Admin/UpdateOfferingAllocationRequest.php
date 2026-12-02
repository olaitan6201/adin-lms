<?php

namespace App\Http\Requests\Admin;

use App\Enums\PermissionCode;
use App\Models\Lecturer;
use App\Services\Authority\ScopedAuthority;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

/**
 * Names the teaching team of one offering from the delivery desk. Both values are lecturer records
 * chosen through the scoped lookup, never typed, and the same staffing authority the staff
 * directory allocation uses applies here: an officer who may not change who teaches may not change
 * it from this drawer either.
 */
final class UpdateOfferingAllocationRequest extends FormRequest
{
    public function authorize(ScopedAuthority $authority): bool
    {
        return $authority->institutionAllows($this->user(), PermissionCode::StaffManage);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'lead_lecturer_id' => ['nullable', 'uuid', 'exists:lecturers,id'],
            'assistant_ids' => ['array'],
            'assistant_ids.*' => ['distinct', 'uuid', 'exists:lecturers,id'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'lead_lecturer_id.exists' => 'That lecturer is not on the staff register.',
            'assistant_ids.*.exists' => 'That lecturer is not on the staff register.',
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            $team = $this->memberIds();

            if ($this->leadId() !== null && in_array($this->leadId(), $this->assistantIds(), true)) {
                $validator->errors()->add(
                    'assistant_ids',
                    'The lead instructor already teaches this offering as the lead, not as an assistant.'
                );
            }

            if ($this->user() !== null && Lecturer::whereIn('id', $team)->where('user_id', $this->user()->id)->exists()) {
                $validator->errors()->add('lead_lecturer_id', 'You cannot allocate your own staff record to an offering.');
            }
        });
    }

    public function leadId(): ?string
    {
        $lead = $this->validated('lead_lecturer_id');

        return $lead === null || $lead === '' ? null : (string) $lead;
    }

    /** @return list<string> */
    public function assistantIds(): array
    {
        return array_values(array_map('strval', (array) ($this->validated('assistant_ids') ?? [])));
    }

    /** @return list<string> */
    private function memberIds(): array
    {
        $lead = $this->leadId();

        return array_values(array_filter([...$this->assistantIds(), $lead]));
    }
}
