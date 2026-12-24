<?php

namespace App\Services\Assessment;

use App\Enums\Assessment\AssessmentEvent;
use App\Models\AssessmentCriterionFeedback;
use App\Models\AssessmentItem;
use App\Models\AssessmentScore;
use App\Models\SubmissionRecipient;
use App\Models\SubmissionVersion;
use App\Models\User;
use App\Policies\AssessmentItemPolicy;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class RecordSubmissionMark
{
    public function __construct(
        private ScoreLedger $ledger,
        private ScoredRubric $rubric,
        private PrivateScripts $files,
        private AssessmentItemPolicy $access,
    ) {}

    public function run(SubmissionVersion $version, User $actor, array $data, ?UploadedFile $script): void
    {
        DB::transaction(function () use ($actor, $data, $script, $version): void {
            $version = SubmissionVersion::lockForUpdate()->findOrFail($version->id);
            abort_if(
                AssessmentScore::where('submission_version_id', $version->id)->exists(),
                409,
                'This submission is already marked and cannot be edited.',
            );
            $item = AssessmentItem::lockForUpdate()->findOrFail($version->submission->assignment->item_id);
            if ($script !== null && ! $version->submission->assignment()->sharedLock()->firstOrFail()->return_marked_script) {
                throw ValidationException::withMessages(['script' => 'This assignment does not return marked scripts.']);
            }
            $recipients = SubmissionRecipient::where('version_id', $version->id)
                ->orderBy('enrolment_id')->pluck('enrolment_id');
            abort_if($recipients->isEmpty(), 422, 'This submission has no frozen recipients.');
            $scored = $this->rubric->score($item->rubric, $data['selections'] ?? []);
            $points = $scored['feedback'] === [] ? (string) $data['points'] : $scored['points'];
            $this->assertPoints($item, $points);
            $penalty = $version->submitted_at->gt($version->submission->assignment->due_at)
                ? $version->submission->assignment->latePenaltyPercent()
                : 0;
            $recorded = $penalty === 0 ? $points : $this->penalised($item, $points, $penalty);
            $audit = $penalty === 0 ? [] : [
                'late_penalty_percent' => $penalty,
                'points_before_penalty' => DeskPoints::show($points),
            ];
            $marked = $script === null ? null : $this->files->store($script)->id;
            $releasedAt = ($data['release'] ?? false) ? now() : null;
            $event = $this->access->mark($actor, $item)
                ? AssessmentEvent::ScoreRecorded
                : AssessmentEvent::ScoreModerated;
            foreach ($recipients as $enrolment) {
                $score = $this->ledger->append($item, $enrolment, $recorded, $data['reason'], $actor->id, [
                    'submission_version_id' => $version->id,
                    'marked_file_id' => $marked,
                    'feedback' => $data['feedback'] ?? null,
                    'released_at' => $releasedAt,
                ], $event, $audit);
                foreach ($scored['feedback'] as $feedback) {
                    AssessmentCriterionFeedback::forceCreate(['score_id' => $score->id] + $feedback);
                }
            }
        }, 3);
    }

    private function assertPoints(AssessmentItem $item, string $points): void
    {
        $value = BigDecimal::of($points);
        abort_if(
            $value->isNegative() || $value->isGreaterThan((string) $item->maximum_score),
            422,
            'Points outside item range.',
        );
    }

    private function penalised(AssessmentItem $item, string $points, int $percent): string
    {
        $deduction = BigDecimal::of((string) $item->maximum_score)
            ->multipliedBy($percent)
            ->dividedBy(100, 8, RoundingMode::HalfUp);
        $recorded = BigDecimal::of($points)->minus($deduction);

        return $recorded->isNegative() ? '0' : (string) $recorded->toScale(2, RoundingMode::HalfUp);
    }
}
