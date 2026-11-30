<?php

namespace App\Http\Requests\Admin;

use App\Enums\UploadRuleGroup;
use App\Services\Learning\ResourceFileFormat;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Edits the institution upload allow-list. Only extensions the private format validator can
 * actually check may be admitted, and executable types are refused whatever is stored.
 */
final class UploadAllowListRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('edit-academic-core') === true;
    }

    /** @return array<string, mixed> */
    public function rules(ResourceFileFormat $format): array
    {
        $known = $format->extensions();

        return [
            'offering' => ['nullable', 'string', 'max:191'],
            'groups' => ['required', 'array', 'max:'.count(UploadRuleGroup::cases())],
            'groups.*.group' => ['required', 'string', Rule::in(array_column(UploadRuleGroup::cases(), 'value')), 'distinct'],
            'groups.*.extensions' => ['present', 'array', 'max:40'],
            'groups.*.extensions.*' => ['string', 'lowercase', Rule::notIn(UploadRuleGroup::NEVER), Rule::in($known)],
        ];
    }

    /** @return list<array{group: string, extensions: list<string>}> */
    public function groups(): array
    {
        return array_values(array_map(
            fn (array $row): array => [
                'group' => (string) $row['group'],
                'extensions' => array_values(array_unique($row['extensions'] ?? [])),
            ],
            (array) $this->validated('groups'),
        ));
    }
}
