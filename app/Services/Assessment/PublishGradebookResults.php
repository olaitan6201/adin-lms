<?php

namespace App\Services\Assessment;

use App\Enums\Assessment\AssessmentEvent;
use App\Enums\Assessment\GradebookReleaseState;
use App\Enums\Assessment\ModerationStatus;
use App\Enums\EnrolmentStatus;
use App\Models\Enrolment;
use App\Models\Grade;
use App\Models\Gradebook;
use App\Models\GradebookPublication;
use App\Models\User;
use DateTimeInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Releases a whole gradebook sheet through the existing per-grade machinery: every registered
 * learner's latest approved revision gains published_at, which is the one condition every learner,
 * guardian and export surface reads. The batch is versioned in gradebook_publications and audited
 * per grade, exactly as the single-grade review does.
 */
final class PublishGradebookResults
{
    public const REASON = 'Released from the gradebook desk.';

    public function __construct(
        private GradebookRelease $release,
        private ScoreLedger $ledger,
    ) {}

    public function run(Gradebook $book, User $actor): GradebookPublication
    {
        return DB::transaction(function () use ($book, $actor): GradebookPublication {
            $locked = Gradebook::lockForUpdate()->findOrFail($book->id);
            $learners = Enrolment::where('offering_id', $locked->offering_id)
                ->where('status', EnrolmentStatus::Registered->value)
                ->lockForUpdate()
                ->pluck('id');
            $summary = $this->release->summarise($locked);
            $this->guard($summary['state'], $summary['learners'], $summary['awaiting']);
            $due = $this->lockForRelease($summary['due']);
            $moment = now();
            $publication = $this->record($locked, $actor, $due, $moment);

            foreach ($due as $grade) {
                $grade->forceFill(['published_at' => $moment])->save();
                $this->ledger->audit(
                    AssessmentEvent::GradePublished,
                    $grade->id,
                    $actor->id,
                    ['reason' => self::REASON, 'publication' => $publication->version, 'revision' => $grade->revision],
                );
            }
            $this->ledger->audit(AssessmentEvent::GradePublished, $publication->id, $actor->id, [
                'reason' => self::REASON,
                'gradebook' => $locked->id,
                'version' => $publication->version,
                'results' => $publication->results,
            ]);

            return $publication;
        });
    }

    /**
     * Institutional preconditions, enforced on the server: nothing to release, or a sheet with any
     * uncomputed or unmoderated result, never publishes partially.
     *
     * @param  array<string, mixed>  $summary
     */
    private function guard(GradebookReleaseState $state, int $learners, int $awaiting): void
    {
        abort_if($state === GradebookReleaseState::NoLearners, 422, 'There is no registered learner on this gradebook yet.');
        abort_if(
            $state === GradebookReleaseState::AwaitingApproval,
            422,
            "{$awaiting} of {$learners} results are not approved for release. Moderate them first.",
        );
        abort_if($state === GradebookReleaseState::Released, 409, 'Every approved result is already released.');
    }

    /**
     * @param  Collection<int, Grade>  $due
     * @return Collection<int, Grade>
     */
    private function lockForRelease(Collection $due): Collection
    {
        $locked = Grade::lockForUpdate()->whereIn('id', $due->pluck('id'))->get();
        $stable = $locked->every(
            fn (Grade $grade): bool => $grade->moderation_status === ModerationStatus::Approved
                && $grade->published_at === null,
        );
        abort_unless($stable && $locked->count() === $due->count(), 409, 'A result changed while publishing. Reload the desk.');

        return $locked->sortBy(fn (Grade $grade): string => (string) $grade->enrolment_id)->values();
    }

    /** @param Collection<int, Grade> $due */
    private function record(Gradebook $book, User $actor, Collection $due, DateTimeInterface $moment): GradebookPublication
    {
        return GradebookPublication::forceCreate([
            'gradebook_id' => $book->id,
            'version' => 1 + (int) GradebookPublication::where('gradebook_id', $book->id)->max('version'),
            'released_by' => $actor->id,
            'released_at' => $moment,
            'results' => $due->count(),
            'reason' => self::REASON,
            'snapshot' => $due->map(fn (Grade $grade): array => [
                'enrolment' => $grade->enrolment_id,
                'revision' => (int) $grade->revision,
                'grade' => $grade->grade,
                'total_percent' => (string) $grade->total_percent,
            ])->all(),
        ]);
    }
}
