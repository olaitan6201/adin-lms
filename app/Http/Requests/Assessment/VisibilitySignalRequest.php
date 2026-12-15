<?php

namespace App\Http\Requests\Assessment;

use App\Enums\Assessment\IntegrityEvent;
use App\Services\Assessment\ExamSession;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * One observation from the paper a candidate is sitting.
 *
 * `observation_id` is the page's receipt for it: the same identifier charged twice would let a lost response
 * and its resend count as two breaches, so the service keeps the receipts it has already honoured. `event`
 * names what happened, and only the kinds a browser can genuinely observe are accepted — an acknowledgement
 * or an auto-submission is the platform's own writing, never the candidate's.
 */
class VisibilitySignalRequest extends FormRequest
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
            'observation_id' => 'sometimes|required|uuid:4',
            'event' => ['sometimes', 'string', Rule::in(IntegrityEvent::reportable())],
        ];
    }

    /** What the page observed, defaulting to the report this endpoint has always carried. */
    public function event(): IntegrityEvent
    {
        return IntegrityEvent::tryFrom((string) $this->input('event')) ?? IntegrityEvent::PageHidden;
    }
}
