<?php

namespace App\Http\Requests\Assessment;

use App\Enums\Assessment\PeerInfluence;
use App\Enums\EnrolmentStatus;
use App\Models\Assignment;
use App\Models\Enrolment;
use App\Models\GroupMember;
use App\Models\StudyGroup;
use App\Services\Assessment\PeerReviewSettings;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * The peer review plan an assignment is given. `peer_review_enabled` off is a complete answer and drops the rest;
 * switching it on has to say who reviews, whether anyone is named, and how much the result is allowed to do.
 *
 * The influence field is where the authority question is settled in the payload: `advisory` is the default and
 * the only value accepted when no weight is offered, so a form cannot accidentally let a peer figure into a mark.
 */
class PeerReviewSettingsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('mark', $this->route('assignment')->item);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'peer_review_enabled' => 'required|boolean',
            'peer_review_reviewers' => [
                'nullable',
                'integer',
                'between:1,'.PeerReviewSettings::MAX_REVIEWERS,
                Rule::requiredIf(fn (): bool => $this->boolean('peer_review_enabled')),
            ],
            'peer_review_blind' => 'nullable|boolean',
            'peer_review_opens_at' => 'nullable|date',
            'peer_review_closes_at' => 'nullable|date|after_or_equal:peer_review_opens_at',
            'peer_review_influence' => [
                'nullable',
                Rule::enum(PeerInfluence::class),
                Rule::requiredIf(fn (): bool => $this->boolean('peer_review_enabled')),
            ],
            'peer_review_weight' => [
                'nullable',
                'integer',
                'between:0,100',
                Rule::when(
                    $this->input('peer_review_influence') === PeerInfluence::Weighted->value,
                    ['required'],
                ),
            ],
        ];
    }

    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($validator->errors()->isNotEmpty() || ! $this->boolean('peer_review_enabled')) {
                return;
            }

            $assignment = $this->route('assignment');

            if ($assignment instanceof Assignment && (int) $this->input('peer_review_reviewers') >= $this->parties($assignment)) {
                $validator->errors()->add(
                    'peer_review_reviewers',
                    'The roster is too small for every script to get that many separate reviewers.',
                );
            }
        }];
    }

    /**
     * How many parties can be booked at all. A reviewer is drawn from outside the authoring party, so a plan that
     * asks for as many reviewers as there are parties can never be filled — with two learners and two reviewers
     * each, the only candidate left for a script is the one that wrote it.
     */
    private function parties(Assignment $assignment): int
    {
        $offering = $assignment->item->gradebook->offering_id;

        if (! $assignment->group_work) {
            return Enrolment::where('offering_id', $offering)
                ->where('status', EnrolmentStatus::Registered)
                ->count();
        }

        return StudyGroup::where('offering_id', $offering)
            ->whereIn('id', GroupMember::select('group_id'))
            ->count();
    }
}
