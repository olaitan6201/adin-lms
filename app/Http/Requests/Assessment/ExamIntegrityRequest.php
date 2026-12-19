<?php

namespace App\Http\Requests\Assessment;

use App\Models\Examination;
use App\Services\Assessment\SebCipher;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

/**
 * The examination-hall conditions a lecturer sets for a sitting that nobody has started yet.
 *
 * Authorization is settled here rather than in the controller so an actor who may not set the conditions
 * never learns which field names the form uses. Every control is optional: a desk that posts one switch
 * changes that switch and leaves the rest of the schedule alone, and the conditions page posts the whole
 * schedule each time so a cleared control arrives as an explicit off.
 *
 * The Safe Exam Browser keys arrive either as the lines the desk pasted or as the list the panel parsed, so
 * they are split and trimmed here and judged as a list by the rules below: a key that is not the 64
 * characters the client prints can never match a client, and accepting it would arm a gate that never fires.
 * A certificate is judged the same way before it is stored: an identity whose public half cannot wrap a key
 * would seal a file no candidate could open, which is a worse failure than a plain one.
 */
class ExamIntegrityRequest extends FormRequest
{
    /** @var list<string> */
    private const SWITCHES = [
        'observe_visibility',
        'require_fullscreen',
        'block_tab_switching',
        'prevent_copy',
        'prevent_print',
        'block_devtools',
        'record_snapshots',
        'auto_submit_on_breach',
        'require_seb',
    ];

    public function authorize(): bool
    {
        return Gate::allows('mark', $this->route('exam')->item);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'observe_visibility' => 'sometimes|boolean',
            'require_fullscreen' => 'sometimes|boolean',
            'block_tab_switching' => 'sometimes|boolean',
            'prevent_copy' => 'sometimes|boolean',
            'prevent_print' => 'sometimes|boolean',
            'block_devtools' => 'sometimes|boolean',
            'record_snapshots' => 'sometimes|boolean',
            'auto_submit_on_breach' => 'sometimes|boolean',
            'require_seb' => 'sometimes|boolean',
            'max_violations' => ['sometimes', 'nullable', 'integer', 'between:0,'.Examination::MAX_VIOLATIONS],
            'seb_keys' => ['sometimes', 'array', 'max:'.Examination::MAX_SEB_KEYS],
            'seb_keys.*' => ['string', 'regex:'.Examination::BROWSER_EXAM_KEY],
            'seb_certificate' => [
                'sometimes',
                'nullable',
                'string',
                'max:'.Examination::MAX_SEB_CERTIFICATE,
                $this->certificateGuard(),
            ],
        ];
    }

    /**
     * The rule for an identity the sitting may be sealed to, said once rather than per field.
     *
     * An empty box is an answer rather than a mistake, so the guard only fires on text that cannot be a
     * certificate: a sitting clears its seal by pasting nothing, and a hall that meant to seal a file finds out
     * at the desk instead of at the download.
     *
     * @return Closure(string, mixed, Closure(string): void): void
     */
    private function certificateGuard(): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail): void {
            if (is_string($value) && trim($value) !== '' && ! SebCipher::accepts(str_replace(["\r\n", "\r"], "\n", trim($value)))) {
                $fail('Paste the whole certificate, from its BEGIN CERTIFICATE line to its END CERTIFICATE line. The private key does not belong here — SEB needs only the public half.');
            }
        };
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'max_violations.integer' => 'Give the breach limit in whole numbers, or leave it empty to count without ending the paper.',
            'max_violations.between' => 'The breach limit is between 0 and '.Examination::MAX_VIOLATIONS.' breaches.',
            'seb_keys.max' => 'One sitting lists at most '.Examination::MAX_SEB_KEYS.' browser builds — the builds you actually hand out, not every version.',
            'seb_keys.*.regex' => 'A Browser Exam Key is the 64 characters the SEB client prints. Paste one key per line, whole.',
        ];
    }

    /**
     * The controls this request carries, in the names the policy is stored under.
     *
     * The keys are handed to `Examination::readLockdown()` as they arrived: that reader trims, drops anything
     * that is not a key, removes repeats and sorts the list, so the same builds pasted in any order are the
     * same policy and the same fingerprint a candidate accepted.
     *
     * @return array<string, mixed>
     */
    public function policy(): array
    {
        $changes = [];

        foreach (self::SWITCHES as $switch) {
            if ($this->has($switch)) {
                $changes[$switch] = $this->boolean($switch);
            }
        }

        if ($this->filled('max_violations')) {
            $changes['max_violations'] = (int) $this->input('max_violations');
        }

        if ($this->has('seb_keys')) {
            $changes['seb_keys'] = $this->input('seb_keys');
        }

        if ($this->has('seb_certificate')) {
            $changes['seb_certificate'] = $this->input('seb_certificate');
        }

        return $changes;
    }

    protected function prepareForValidation(): void
    {
        $pasted = $this->input('seb_keys');

        if (! is_string($pasted)) {
            return;
        }

        $lines = preg_split('/\R/', $pasted) ?: [];
        $lines = array_map(trim(...), $lines);
        $this->merge(['seb_keys' => array_values(array_filter($lines, fn (string $line): bool => $line !== ''))]);
    }
}
