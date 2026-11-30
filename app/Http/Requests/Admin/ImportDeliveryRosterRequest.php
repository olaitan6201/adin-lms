<?php

namespace App\Http\Requests\Admin;

use App\Models\Offering;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\UploadedFile;
use LogicException;

/**
 * Carries a registrar registrations export into the delivery desk. Same feed contract, size and
 * authority as the student directory importer: student_id, offering_id, status, revision. Rows are
 * keyed by the upstream identifiers, so a replay is safe and a withdrawn row revokes access
 * without deleting the academic history already recorded against the enrolment.
 */
final class ImportDeliveryRosterRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('importRoster', Offering::class) === true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'feed' => ['required', 'file', 'max:7800', 'extensions:csv'],
        ];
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
