<?php

namespace App\Services\Lecturer;

use App\Enums\EnrolmentStatus;
use App\Models\AssessmentItem;
use App\Models\AssessmentScore;
use App\Models\Enrolment;
use App\Models\Grade;
use App\Models\Gradebook;
use App\Models\Offering;
use App\Models\User;
use App\Services\Assessment\GradeCalculation;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Saves the lecturer score sheet: every learner whose items are all marked and who has no result
 * yet gets their first result computed, which places the row in moderation for approval. Incomplete
 * rows stay open for entry, and rows already in moderation, approved or published are not touched.
 */
final class LecturerGradebookSave
{
    public function __construct(private readonly GradeCalculation $calculator) {}

    public function run(Offering $offering, User $actor): int
    {
        $book = Gradebook::query()->where('offering_id', $offering->id)->firstOrFail();
        $items = AssessmentItem::query()->where('gradebook_id', $book->id)->pluck('id');
        $learners = Enrolment::query()
            ->where('offering_id', $offering->id)
            ->where('status', EnrolmentStatus::Registered->value)
            ->get(['id', 'student_id']);

        return $this->eachLearner($book, $items, $learners, $actor);
    }

    /**
     * One transaction per learner. GradeCalculation::compute() asks for three deadlock attempts, but Laravel
     * throws DeadlockException instead of retrying once it is a nested transaction, so a batch-wide transaction
     * turned transient InnoDB contention into a lost run; it also held every enrolment lock in the offering
     * until the last grade was written. {@see graded()} skips what an earlier pass already recorded, which makes
     * a stopped run resumable rather than half-applied.
     *
     * @param  Collection<int, string>  $items
     * @param  Collection<int, Enrolment>  $learners
     */
    private function eachLearner(Gradebook $book, Collection $items, Collection $learners, User $actor): int
    {
        $saved = 0;

        foreach ($learners->sortBy('id') as $learner) {
            if ($this->graded($book, (string) $learner->id) || ! $this->complete($items, (string) $learner->id)) {
                continue;
            }

            DB::transaction(function () use ($book, $learner, $actor): void {
                Enrolment::query()->whereKey($learner->id)->lockForUpdate()->first();
                $this->calculator->compute($book, $learner, $actor);
            }, 3);
            $saved++;
        }

        return $saved;
    }

    private function graded(Gradebook $book, string $enrolment): bool
    {
        return Grade::query()
            ->where('policy_id', $book->policy_id)
            ->where('enrolment_id', $enrolment)
            ->exists();
    }

    /** @param Collection<int, string> $items */
    private function complete(Collection $items, string $enrolment): bool
    {
        if ($items->isEmpty()) {
            return false;
        }

        $marked = AssessmentScore::query()
            ->whereIn('item_id', $items)
            ->where('enrolment_id', $enrolment)
            ->distinct()
            ->count('item_id');

        return $marked === $items->count();
    }
}
