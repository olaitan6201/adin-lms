<?php

namespace App\Http\Requests\Assessment;

use App\Services\Assessment\ExamSession;
use Illuminate\Foundation\Http\FormRequest;

/**
 * One webcam frame from the paper a candidate is sitting.
 *
 * The page brings a picture and nothing else — not a timestamp, not a reason, not whose attempt it is:
 * those are the server's to know, and `PrivateFrames` re-checks them under the locked attempt row. The
 * size ceiling is the browser canvas's own output with room to spare: a frame this endpoint accepts is
 * a frame the hall then stores for the whole of its stated retention, so generosity here is storage the
 * institution pays for and a candidate was never promised.
 */
class ProctorFrameRequest extends FormRequest
{
    public function authorize(ExamSession $sessions): bool
    {
        $sessions->authorize($this->user(), $this->route('attempt'));

        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'frame' => ['required', 'file', 'image', 'mimes:jpeg', 'max:320'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'frame.required' => 'Attach the picture the camera captured.',
            'frame.image' => 'The hall only keeps pictures, not files of another kind.',
            'frame.mimes' => 'The frame has to be a JPEG, the one picture form the hall stores.',
            'frame.max' => 'The frame must be 320 KiB or smaller.',
        ];
    }
}
