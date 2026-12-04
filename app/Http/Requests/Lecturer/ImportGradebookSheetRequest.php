<?php

namespace App\Http\Requests\Lecturer;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\UploadedFile;
use LogicException;

/**
 * Carries the score sheet the lecturer downloaded and edited back into the desk. The file is a CSV;
 * the import service, not this request, verifies that its header is the current sheet and that
 * every row belongs to a registered learner of the offering.
 */
final class ImportGradebookSheetRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'sheet' => ['required', 'file', 'max:2048', 'extensions:csv,txt'],
        ];
    }

    public function sheetFile(): UploadedFile
    {
        $file = $this->validated('sheet');

        if (! $file instanceof UploadedFile) {
            throw new LogicException('Expected a validated score sheet upload.');
        }

        return $file;
    }
}
