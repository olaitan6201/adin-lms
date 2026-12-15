<?php

namespace App\Http\Requests\Assessment;

use App\Models\AssessmentItem;
use App\Models\SubmissionReview;
use App\Services\Assessment\ScoredRubric;
use Brick\Math\BigDecimal;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\ValidationException;
use Illuminate\Validation\Validator;

/**
 * What a reviewer sends back: the levels chosen on the assignment's own rubric, or a total when the item has no
 * rubric, plus the written comment. The selections are validated through the same scorer a lecturer marks with, so
 * a peer cannot choose a level from a different rubric — and the points that follow are derived on the server,
 * never trusted from the form.
 */
class PeerReviewSubmitRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('reviews', $this->route('review'));
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'comment' => 'required|string|max:8000',
            'points' => 'nullable|decimal:0,8|min:0',
            'selections' => 'nullable|array|min:1|max:50',
            'selections.*' => 'required|array',
            'selections.*.criterion' => 'required|uuid',
            'selections.*.level' => 'required|uuid',
            'selections.*.feedback' => 'nullable|string|max:6000',
        ];
    }

    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            $review = $this->route('review');

            if (! $review instanceof SubmissionReview) {
                return;
            }

            $item = $review->version->submission->assignment->item;
            $this->assertShape($validator, $item, $validator->getData());
        }];
    }

    /**
     * A rubric item is scored by choosing levels and nothing else; an item without one is scored by a total. The
     * same pair of doors a lecturer's mark answers to, so a reviewer is never asked for a figure the rubric owns.
     *
     * @param  array<string, mixed>  $data
     */
    private function assertShape(Validator $validator, AssessmentItem $item, array $data): void
    {
        $rubric = $item->rubric['criteria'] ?? [];

        if ($rubric === []) {
            $this->assertTotal($validator, $item, $data);

            return;
        }

        $this->assertSelections($validator, $item, $data);
    }

    /** @param array<string, mixed> $data */
    private function assertTotal(Validator $validator, AssessmentItem $item, array $data): void
    {
        if (($data['points'] ?? null) === null) {
            $validator->errors()->add('points', 'Enter the total points for this work.');
        }

        if (($data['selections'] ?? null) !== null) {
            $validator->errors()->add('selections', 'This item does not use a scored rubric.');
        }

        if (($data['points'] ?? null) !== null
            && BigDecimal::of((string) $data['points'])->isGreaterThan((string) $item->maximum_score)) {
            $validator->errors()->add('points', 'Points exceed the item maximum.');
        }
    }

    /** @param array<string, mixed> $data */
    private function assertSelections(Validator $validator, AssessmentItem $item, array $data): void
    {
        if (($data['points'] ?? null) !== null) {
            $validator->errors()->add('points', 'Rubric reviews derive points from the selected levels.');
        }

        if (($data['selections'] ?? null) === null) {
            $validator->errors()->add('selections', 'Select a level for every rubric criterion.');

            return;
        }

        try {
            app(ScoredRubric::class)->score($item->rubric, $data['selections']);
        } catch (ValidationException $exception) {
            $validator->errors()->add('selections', $exception->errors()['selections'][0]);
        }
    }
}
