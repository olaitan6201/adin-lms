<?php

namespace Database\Seeders;

use App\Enums\Assessment\ReviewDecision;
use App\Models\AssessmentItem;
use App\Models\Enrolment;
use App\Models\Grade;
use App\Models\Gradebook;
use App\Models\GradeInput;
use App\Models\User;
use App\Services\Assessment\GradeCalculation;
use App\Services\Assessment\ModerateResult;
use App\Services\Assessment\ScoreLedger;
use Brick\Math\BigDecimal;
use Brick\Math\BigRational;
use Brick\Math\RoundingMode;
use Illuminate\Support\Collection;

/**
 * A demo result built the way the desks build one: a mark on every record the sheet carries, the
 * calculation that freezes those marks into a result with its component inputs, then the officer's
 * approval and release. A seeded result therefore opens on the moderation desk with the marks, the
 * marker's reason and the decision trail an officer leaves behind, not a percentage written onto a row
 * that has nothing under it.
 */
final class DemoResultRelease
{
    private const MARKED = 'Mark recorded against the demo sheet.';

    private const CORRECTION = 'Re-mark the records against the guide before this result goes out.';

    private const APPROVED = 'Checked against the rubric and the scale pinned for the admission set.';

    private const RELEASED = 'Released from the gradebook desk.';

    public function __construct(
        private readonly ScoreLedger $ledger,
        private readonly GradeCalculation $calculator,
        private readonly ModerateResult $moderator,
    ) {}

    /** Whether a result for this learner was already frozen from marks, so a reseed leaves the sheet alone. */
    public function calculated(Enrolment $enrolment): bool
    {
        return GradeInput::whereIn('grade_id', Grade::where('enrolment_id', $enrolment->id)->select('id'))->exists();
    }

    /**
     * One learner end to end: the sheet marked, the result calculated, approved and released. The lecturer
     * who marked it is the one the calculation desk lets freeze a result, so the trail names them and the
     * officer for the decision stamps, not one person for all five steps.
     */
    public function release(Gradebook $book, Enrolment $enrolment, User $marker, User $officer, int $percent): void
    {
        $this->mark($book, $enrolment, $marker, $percent);
        $this->approve($this->calculator->compute($book, $enrolment, $marker), $officer);
    }

    /**
     * The correction round, which is what the desk has to read to be worth opening: the first result is
     * calculated and sent back to the marker, the re-mark is recalculated, and only the new revision is
     * approved and released. The superseded revision keeps the officer's request and never goes out.
     */
    public function releaseAfterCorrection(
        Gradebook $book,
        Enrolment $enrolment,
        User $marker,
        User $officer,
        int $percent,
        int $revised,
    ): void {
        $this->mark($book, $enrolment, $marker, $percent);
        $requested = $this->calculator->compute($book, $enrolment, $marker);
        $this->moderator->run($requested, $this->asked(ReviewDecision::Correct, self::CORRECTION), $officer);
        $this->mark($book, $enrolment, $marker, $revised);
        $this->approve($this->calculator->compute($book, $enrolment, $marker), $officer);
    }

    /**
     * A mark on every record the sheet carries, at the one ratio that pools to the asked percentage: each
     * record takes the same fraction of its own maximum, and the calculation weighs those fractions by the
     * records' shares, so the figure it freezes is the one asked for. A record the teaching week already
     * marked gains a fresh revision, exactly as a re-mark does.
     */
    private function mark(Gradebook $book, Enrolment $enrolment, User $marker, int $percent): void
    {
        $records = AssessmentItem::with('gradebook')->where('gradebook_id', $book->id)->orderBy('id')->get();
        $ratio = BigRational::of((string) $percent)->dividedBy($this->shares($records)->toBigRational());

        foreach ($records as $item) {
            $points = $ratio->multipliedBy((string) $item->maximum_score)->toScale(2, RoundingMode::HalfUp);
            $this->ledger->append($item, $enrolment->id, (string) $points, self::MARKED, $marker->id);
        }
    }

    /** The percentage the sheet divides between its records, which is what the calculation must add up to. */
    private function shares(Collection $records): BigDecimal
    {
        $shares = BigDecimal::zero();
        foreach ($records as $item) {
            $shares = $shares->plus((string) $item->weight_percent);
        }

        return $shares;
    }

    /** The officer's two own stamps: the approval a result needs before it may go out, then the release. */
    private function approve(Grade $grade, User $officer): void
    {
        $this->moderator->run($grade, $this->asked(ReviewDecision::Approve, self::APPROVED), $officer);
        $this->moderator->run($grade, $this->asked(ReviewDecision::Publish, self::RELEASED), $officer);
    }

    /** @return array{decision: string, reason: string} */
    private function asked(ReviewDecision $decision, string $reason): array
    {
        return ['decision' => $decision->value, 'reason' => $reason];
    }
}
