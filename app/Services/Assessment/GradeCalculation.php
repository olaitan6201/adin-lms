<?php

namespace App\Services\Assessment;

use App\Enums\Assessment\AssessmentEvent;
use App\Enums\Assessment\RoundingRule;
use App\Models\AssessmentItem;
use App\Models\AssessmentScore;
use App\Models\Enrolment;
use App\Models\Grade;
use App\Models\Gradebook;
use App\Models\GradeInput;
use App\Models\User;
use Brick\Math\BigRational;
use Illuminate\Support\Facades\DB;

/**
 * Freezes a learner's result from the marks on the score ledger and the weights the sheet carries.
 *
 * Each component's percentage is pooled across its records: the marks obtained over the marks obtainable,
 * multiplied by the component's share. `WeightShares` divides that share in proportion to the member maxima,
 * so adding each record's own (points / maximum x share) reaches the same figure as (sum of points / sum of
 * maxima x share) without the sheet having to hold a separate component total.
 */
class GradeCalculation
{
    public function __construct(
        private readonly GradeBands $bands,
        private readonly AdmissionSets $sets,
    ) {}

    public function compute(Gradebook $book, Enrolment $enrolment, User $user): Grade
    {
        return DB::transaction(function () use ($book, $enrolment, $user) {
            $book = Gradebook::lockForUpdate()->findOrFail($book->id);
            Enrolment::where('offering_id', $book->offering_id)->lockForUpdate()->findOrFail($enrolment->id);
            $total = BigRational::zero();
            $weights = BigRational::zero();
            $inputs = [];
            foreach (AssessmentItem::where('gradebook_id', $book->id)->orderBy('id')->get() as $item) {
                $score = AssessmentScore::where('item_id', $item->id)
                    ->where('enrolment_id', $enrolment->id)
                    ->latest('revision')
                    ->first();
                abort_unless($score, 422, 'Every item needs a recorded mark.');
                $weights = $weights->plus((string) $item->weight_percent);
                $contribution = BigRational::of((string) $score->points)
                    ->multipliedBy((string) $item->weight_percent)
                    ->dividedBy((string) $item->maximum_score);
                $total = $total->plus($contribution);
                $inputs[] = [
                    'score_id' => $score->id,
                    'maximum_score' => $item->maximum_score,
                    'applied_weight' => $item->weight_percent,
                ];
            }

            abort_unless($weights->isEqualTo(100), 422, 'Weights must total 100%.');
            $rule = $book->policy->rounding_rule;
            abort_if($rule === RoundingRule::None, 422, 'A rounding policy is required for weighted results.');
            $percent = PercentPoints::of($total, $rule->mode());
            $label = $this->bands
                ->forPolicy($book->policy_id, $this->sets->forEnrolment($enrolment))
                ->where('minimum_percent', '<=', $percent)
                ->orderByDesc('minimum_percent')
                ->value('grade');
            abort_unless($label !== null, 422, 'No matching grade boundary.');
            $grade = Grade::forceCreate([
                'enrolment_id' => $enrolment->id,
                'policy_id' => $book->policy_id,
                'revision' => 1 + Grade::where('enrolment_id', $enrolment->id)->max('revision'),
                'total_percent' => $percent,
                'grade' => $label,
            ]);
            foreach ($inputs as $input) {
                GradeInput::forceCreate(['grade_id' => $grade->id] + $input);
            }

            app(ScoreLedger::class)->audit(AssessmentEvent::GradeCalculated, $grade, $user->id);

            return $grade;
        }, 3);
    }
}
