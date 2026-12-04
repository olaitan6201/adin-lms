<?php

namespace App\Services\Assessment;

use App\Enums\Assessment\AssessmentEvent;
use App\Models\AssessmentItem;
use App\Models\AssessmentScore;
use App\Models\AuditLog;
use App\Models\Enrolment;
use Brick\Math\BigDecimal;
use Illuminate\Database\Eloquent\Model;

class ScoreLedger
{
    /** Caller owns the transaction. */
    public function append(
        AssessmentItem $item,
        string $enrolment,
        string $points,
        string $reason,
        ?string $actor,
        array $evidence = [],
        AssessmentEvent $event = AssessmentEvent::ScoreRecorded,
        array $audit = [],
    ): AssessmentScore {
        Enrolment::where('offering_id', $item->gradebook->offering_id)->lockForUpdate()->findOrFail($enrolment);
        abort_if(
            BigDecimal::of($points)->isNegative() || BigDecimal::of($points)->isGreaterThan((string) $item->maximum_score),
            422,
            'Points outside item range.',
        );
        $previous = AssessmentScore::where('item_id', $item->id)
            ->where('enrolment_id', $enrolment)
            ->latest('revision')
            ->lockForUpdate()
            ->first(['revision', 'points']);
        $revision = 1 + (int) ($previous?->revision ?? 0);
        $score = AssessmentScore::forceCreate([
            'item_id' => $item->id,
            'enrolment_id' => $enrolment,
            'revision' => $revision,
            'points' => $points,
            'reason' => $reason,
            'changed_by' => $actor,
            'changed_at' => now(),
        ] + $evidence);
        $details = [
            'revision' => $revision,
            'reason' => $reason,
            'released' => isset($evidence['released_at']),
        ];
        if ($event === AssessmentEvent::ScoreModerated && $previous !== null) {
            $details['learner_id'] = $enrolment;
            $details['supersedes'] = $previous->revision;
            $details['previous_points'] = DeskPoints::show((string) $previous->points);
        }
        $this->audit($event, $score, $actor, [...$details, ...$audit]);

        return $score;
    }

    public function audit(
        AssessmentEvent $action,
        Model $subject,
        ?string $actor,
        array $details = [],
        ?string $attempt = null,
    ): void {
        AuditLog::forceCreate([
            'action' => $action->value,
            'subject_key' => AuditLog::subject($subject),
            'actor_id' => $actor,
            'occurred_at' => now(),
            'details' => $details,
            'attempt_id' => $attempt,
        ]);
    }
}
