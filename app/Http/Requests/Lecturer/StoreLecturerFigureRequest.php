<?php

namespace App\Http\Requests\Lecturer;

use App\Http\Requests\Assessment\UploadFigureRequest;

/**
 * Attaching a figure to a question the lecturer is authoring. The lecturer profile is the gate; the
 * figure itself carries no course, and it is only ever readable through the signed URL of the question
 * that cites it.
 */
final class StoreLecturerFigureRequest extends UploadFigureRequest
{
    public function authorize(): bool
    {
        return $this->user()?->lecturer !== null;
    }
}
