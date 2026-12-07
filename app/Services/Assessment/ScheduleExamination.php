<?php

namespace App\Services\Assessment;

use App\Enums\Assessment\AssessmentEvent;
use App\Models\AssessmentItem;
use App\Models\AuditLog;
use App\Models\Examination;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Schedules a sitting on an unconfigured examination item and records who did it.
 *
 * The total the lecturer set as obtainable becomes the item's maximum, which is what every reader of the
 * gradebook divides by: marks scored over marks obtainable, times the weight the item carries.
 */
final class ScheduleExamination
{
    public function __construct(private BuildExamination $build) {}

    public function run(AssessmentItem $item, array $data, User $actor): Examination
    {
        return DB::transaction(function () use ($item, $data, $actor): Examination {
            $item = AssessmentItem::lockForUpdate()->findOrFail($item->id);
            $item->forceFill([
                'title' => $data['title'],
                'maximum_score' => (string) $data['obtainable'],
            ])->save();
            $this->build->run($item, $data);
            $exam = Examination::where('item_id', $item->id)->firstOrFail();
            AuditLog::forceCreate([
                'action' => AssessmentEvent::ExaminationScheduled->value,
                'actor_id' => $actor->id,
                'subject_key' => AuditLog::subject($exam),
                'occurred_at' => now(),
                'details' => [
                    'item' => $item->id,
                    'title' => $item->title,
                    'obtainable' => (string) $item->maximum_score,
                    'questions' => $exam->slots()->count(),
                    'opens_at' => $exam->opens_at->toIso8601String(),
                    'closes_at' => $exam->closes_at->toIso8601String(),
                ],
            ]);

            return $exam;
        });
    }
}
