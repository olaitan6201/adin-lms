<?php

namespace App\Http\Requests\Admin;

use App\Enums\Assessment\GradebookReleaseState;
use App\Models\Gradebook;
use App\Policies\AssessmentItemPolicy;
use App\Services\Assessment\GradebookRelease;
use App\Services\Lookups\OfferingReference;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

/**
 * Publishing a whole gradebook sheet. The release authority is the examination-officer policy the
 * single-grade review uses, and the sheet preconditions are re-checked here and again by the
 * publish service under the row locks; the client state is never trusted.
 */
final class PublishGradebookResultsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null
            && app(AssessmentItemPolicy::class)->examOfficer($this->user());
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'offering' => ['required', 'string', 'max:191'],
        ];
    }

    public function after(Validator $validator, GradebookRelease $release): Closure
    {
        return function () use ($release, $validator): void {
            if (! OfferingReference::names((string) $this->validated('offering'))) {
                $validator->errors()->add('offering', 'Choose the course offering from the search results.');

                return;
            }

            foreach ($this->blockers($release) as $field => $message) {
                $validator->errors()->add($field, $message);
            }
        };
    }

    /** @return array<string, string> */
    private function blockers(GradebookRelease $release): array
    {
        $summary = $release->summarise($this->book());

        return match ($summary['state']) {
            GradebookReleaseState::NoLearners => [
                'publish' => 'There is no registered learner on this gradebook yet.',
            ],
            GradebookReleaseState::AwaitingApproval => [
                'publish' => "{$summary['awaiting']} of {$summary['learners']} results are not approved for release. Moderate them first.",
            ],
            GradebookReleaseState::Released => [
                'publish' => 'Every approved result is already released.',
            ],
            default => [],
        };
    }

    public function book(): Gradebook
    {
        $offering = OfferingReference::find((string) $this->validated('offering'));

        return Gradebook::query()->where('offering_id', $offering->id)->firstOrFail();
    }
}
