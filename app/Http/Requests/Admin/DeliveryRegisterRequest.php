<?php

namespace App\Http\Requests\Admin;

use App\Enums\OfferingDeliveryMode;
use App\Enums\OfferingStatus;
use App\Models\Lecturer;
use App\Models\Semester;
use App\Services\Academics\OfferingIntake;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * The narrowing the delivery register is read with. Every facet is one the desk already serves as a
 * choice list or a scoped lookup — the lifecycle state from the pipeline cards, the term, the section
 * and the mode from the intake choices, the lead instructor from the lecturer lookup — so nobody types
 * an institutional reference, and the server revalidates each value it is asked to filter on.
 *
 * Read open to the catalogue desk ({@see OfferingCatalogueRequest}), which serves the same facets
 * under a wider gate and overrides only {@see self::authorize()}; the rules and the facet readers
 * below stay the single definition of what a register narrowing may name.
 */
class DeliveryRegisterRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('manage-delivery-links') === true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'offering_page' => ['nullable', 'integer', 'min:1'],
            'state' => ['nullable', Rule::enum(OfferingStatus::class)],
            'q' => ['nullable', 'string', 'max:100'],
            'term' => ['nullable', 'uuid', Rule::exists(Semester::class, 'id')],
            'section' => ['nullable', Rule::in(OfferingIntake::sections())],
            'mode' => ['nullable', Rule::enum(OfferingDeliveryMode::class)],
            'lead' => ['nullable', 'uuid', Rule::exists(Lecturer::class, 'id')],
        ];
    }

    /**
     * The facets in play, blank choices dropped so an untouched filter row reads as the whole register.
     *
     * @return array<string, string>
     */
    public function registerFilters(): array
    {
        return collect($this->validated())
            ->except('offering_page')
            ->map(fn (?string $value): string => trim((string) $value))
            ->filter(fn (string $value): bool => $value !== '')
            ->all();
    }

    public function registerPage(): int
    {
        return (int) ($this->validated('offering_page') ?? 1);
    }
}
