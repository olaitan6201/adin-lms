<?php

namespace App\Http\Requests\Admin;

use App\Models\Offering;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Chooses the offering whose teaching structure is copied into the route-bound offering. The
 * source comes from the copy lookup, so no operator types an identifier, and the server
 * revalidates the uuid here. Which source is admissible for this destination is a data question
 * answered by DeliveryCopy::into(), which reports it against the source_id field.
 */
final class CopyOfferingStructureRequest extends FormRequest
{
    private ?Offering $source = null;

    public function authorize(): bool
    {
        $offering = $this->route('offering');

        return $offering instanceof Offering && $this->user()?->can('copyStructure', $offering) === true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'source_id' => ['required', 'uuid', 'exists:offerings,id'],
        ];
    }

    public function sourceId(): string
    {
        return (string) $this->validated('source_id');
    }

    /** The offering the operator chose to copy from; the `exists` rule above already proved it resolves. */
    public function source(): Offering
    {
        return $this->source ??= Offering::query()->findOrFail($this->sourceId());
    }

    /** @return array{source_id: string} The shape OfferingLifecycle::change('copy', …) expects. */
    public function payload(): array
    {
        return ['source_id' => $this->sourceId()];
    }
}
