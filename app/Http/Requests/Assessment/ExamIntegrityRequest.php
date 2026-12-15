<?php

namespace App\Http\Requests\Assessment;

use App\Models\Examination;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

/**
 * The examination-hall conditions a lecturer sets for a sitting that nobody has started yet.
 *
 * Authorization is settled here rather than in the controller so an actor who may not set the conditions
 * never learns which field names the form uses. Every control is optional: a desk that posts one switch
 * changes that switch and leaves the rest of the schedule alone, and the conditions page posts the whole
 * schedule each time so a cleared control arrives as an explicit off.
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
            'max_violations' => ['sometimes', 'nullable', 'integer', 'between:0,'.Examination::MAX_VIOLATIONS],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'max_violations.integer' => 'Give the breach limit in whole numbers, or leave it empty to count without ending the paper.',
            'max_violations.between' => 'The breach limit is between 0 and '.Examination::MAX_VIOLATIONS.' breaches.',
        ];
    }

    /**
     * The controls this request carries, in the names the policy is stored under.
     *
     * @return array<string, bool|int>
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

        return $changes;
    }
}
