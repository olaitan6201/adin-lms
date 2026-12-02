<?php

namespace App\Http\Requests\Admin;

use App\Models\Offering;
use App\Services\Lookups\OfferingReference;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\Validator;
use LogicException;

/**
 * Carries a registrar's per-offering registrations export into the delivery desk. The operator picks
 * the offering from the desk lookup and uploads the file; the server resolves that pick to the stable
 * upstream offering reference, so no identifier is typed and no feed row can reach another offering.
 * Rows are keyed by the upstream student identifier, so a replay is safe and a withdrawn row revokes
 * access without deleting the academic history already recorded against the enrolment.
 */
final class ImportDeliveryRosterRequest extends FormRequest
{
    private ?Offering $offering = null;

    public function authorize(): bool
    {
        return $this->user()?->can('importRoster', Offering::class) === true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'feed' => ['required', 'file', 'max:7800', 'extensions:csv'],
            'offering' => ['required', 'string', 'max:191'],
        ];
    }

    /**
     * The picked offering has to be one this institution has. A reference that resolves to nothing is
     * reported against the picker rather than as a broken upload; a blank pick is the `required` rule's
     * own to report.
     */
    public function after(Validator $validator): Closure
    {
        return function () use ($validator): void {
            $reference = trim((string) $this->input('offering'));
            if ($reference === '' || OfferingReference::names($reference)) {
                return;
            }

            $validator->errors()->add('offering', 'Choose the offering this feed belongs to from the register.');
        };
    }

    /** The offering the operator chose; the `after` hook above already proved the reference resolves. */
    public function offering(): Offering
    {
        return $this->offering ??= OfferingReference::find((string) $this->validated('offering'));
    }

    public function feedFile(): UploadedFile
    {
        $file = $this->validated('feed');
        if (! $file instanceof UploadedFile) {
            throw new LogicException('Expected a validated roster feed upload.');
        }

        return $file;
    }
}
