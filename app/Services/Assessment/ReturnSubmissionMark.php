<?php

namespace App\Services\Assessment;

use App\Enums\Assessment\AssessmentEvent;
use App\Models\AssessmentItem;
use App\Models\AssessmentScore;
use App\Models\SubmissionRecipient;
use App\Models\SubmissionVersion;
use App\Models\User;
use App\Policies\AssessmentItemPolicy;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ReturnSubmissionMark
{
    public function __construct(
        private ScoreLedger $ledger,
        private PrivateScripts $files,
        private AssessmentItemPolicy $access,
    ) {}

    public function run(SubmissionVersion $version, User $actor, ?UploadedFile $script): void
    {
        DB::transaction(function () use ($version, $actor, $script): void {
            $version = SubmissionVersion::lockForUpdate()->findOrFail($version->id);
            $item = AssessmentItem::lockForUpdate()->findOrFail($version->submission->assignment->item_id);
            abort_unless($this->access->administers($actor, $item), 403);
            if ($script !== null && ! $version->submission->assignment()->sharedLock()->firstOrFail()->return_marked_script) {
                throw ValidationException::withMessages(['script' => 'This assignment does not return marked scripts.']);
            }
            $recipients = SubmissionRecipient::where('version_id', $version->id)->pluck('enrolment_id');
            $scores = AssessmentScore::where('item_id', $item->id)
                ->where('submission_version_id', $version->id)
                ->whereIn('enrolment_id', $recipients)
                ->orderByDesc('revision')->lockForUpdate()->get()->unique('enrolment_id');
            abort_if($scores->isEmpty() || $scores->count() !== $recipients->count(), 409, 'Mark this submission before returning it.');
            if ($scores->every(fn (AssessmentScore $score): bool => $score->released_at?->lte(now()) ?? false)) {
                return;
            }

            $marked = $script === null ? null : $this->files->store($script)->id;
            $moment = now();
            foreach ($scores as $score) {
                $score->forceFill(['released_at' => $moment] + ($marked === null ? [] : ['marked_file_id' => $marked]))->save();
            }
            $this->ledger->audit(AssessmentEvent::AssignmentReturned, $version, $actor->id, [
                'scores' => $scores->pluck('id')->values()->all(),
                'recipients' => $recipients->all(),
                'marked_file_id' => $marked,
            ]);
        });
    }
}
