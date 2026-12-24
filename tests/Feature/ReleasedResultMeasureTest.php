<?php

namespace Tests\Feature;

use App\Enums\Assessment\ModerationStatus;
use App\Enums\EnrolmentStatus;
use App\Models\Enrolment;
use App\Models\Grade;
use App\Models\Offering;
use App\Models\User;
use App\Services\Lecturer\ReleasedResults;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\BuildsWorkloadResults;
use Tests\TestCase;

/**
 * The released-result measure the lecturer panels average and band, held against the one gate every other
 * read applies.
 *
 * The workload totals, the lecturer overview mean and the courses band each carried their own copy of this
 * walk, and each copy stated only two of the four release conditions. A result whose moderation had been
 * reopened after publication therefore moved the lecturer's numbers while the learner's own record refused
 * to show it, and such a later revision hid the released result beneath it. These tests pin the measure to
 * the gate the Grade model owns.
 */
final class ReleasedResultMeasureTest extends TestCase
{
    use BuildsWorkloadResults;
    use RefreshDatabase;

    private Offering $course;

    private Offering $elsewhere;

    private User $approver;

    protected function setUp(): void
    {
        parent::setUp();
        $this->course = Offering::factory()->create();
        $this->elsewhere = Offering::factory()->create();
        $this->approver = User::factory()->create();
    }

    public function test_a_published_result_whose_moderation_was_reopened_leaves_the_measure(): void
    {
        $seat = $this->enrolment();
        $released = $this->grade($seat, '70.00000000', 1, true, $this->approver);
        $reopened = $this->grade($seat, '95.00000000', 2, true, $this->approver);
        $reopened->forceFill(['moderation_status' => ModerationStatus::Pending])->save();

        $this->assertSame([$released->id], $this->measure());
        $this->assertFalse(Grade::published()->whereKey($reopened->id)->exists());
    }

    public function test_a_released_revision_only_yields_to_a_later_released_revision(): void
    {
        $seat = $this->enrolment();
        $this->grade($seat, '70.00000000', 1, true, $this->approver);
        $unapproved = $this->grade($seat, '88.00000000', 2, false, $this->approver);
        $unapproved->forceFill(['approved_at' => now()])->save();
        $newest = $this->grade($seat, '84.00000000', 3, true, $this->approver);

        $this->assertSame([$newest->id], $this->measure());
    }

    public function test_a_result_published_for_a_later_moment_is_not_read_as_released(): void
    {
        $seat = $this->enrolment();
        $released = $this->grade($seat, '70.00000000', 1, true, $this->approver);
        $scheduled = $this->grade($seat, '99.50000000', 2, true, $this->approver);
        $scheduled->forceFill(['published_at' => now()->addDay()])->save();

        $this->assertSame([$released->id], $this->measure());
    }

    public function test_a_withdrawn_seat_and_another_offering_are_outside_the_measure(): void
    {
        $released = $this->grade($this->enrolment(), '70.00000000', 1, true, $this->approver);
        $this->grade($this->enrolment('withdrawn'), '40.00000000', 1, true, $this->approver);
        $this->grade($this->enrolment(other: $this->elsewhere), '30.00000000', 1, true, $this->approver);

        $this->assertSame([$released->id], $this->measure());
    }

    public function test_the_measure_and_the_published_scope_agree_on_the_released_revision_of_each_seat(): void
    {
        $first = $this->enrolment();
        $second = $this->enrolment();
        $this->grade($first, '70.00000000', 1, true, $this->approver);
        $this->grade($first, '95.00000000', 2, false, $this->approver);
        $this->grade($second, '55.00000000', 1, true, $this->approver);
        $this->grade($second, '65.00000000', 2, true, $this->approver);

        $this->assertSame($this->crownedByScope(), $this->measure());
    }

    /** @return list<string> */
    private function measure(): array
    {
        return ReleasedResults::in([$this->course->id])->orderBy('g.id')->pluck('g.id')->all();
    }

    /**
     * The same answer taken the long way: the published scope, newest released revision per seat, which is
     * how the gradebook desk and the learner's record crown their results.
     *
     * @return list<string>
     */
    private function crownedByScope(): array
    {
        return Grade::published()
            ->whereIn('enrolment_id', $this->seatIds())
            ->get(['id', 'enrolment_id', 'revision'])
            ->groupBy('enrolment_id')
            ->map(fn ($trail) => $trail->sortByDesc('revision')->first()->id)
            ->sort()
            ->values()
            ->all();
    }

    /** @return list<string> */
    private function seatIds(): array
    {
        return Enrolment::where('offering_id', $this->course->id)
            ->where('status', EnrolmentStatus::Registered)
            ->pluck('id')
            ->all();
    }

    private function enrolment(?string $state = null, ?Offering $other = null): Enrolment
    {
        $seat = Enrolment::factory();
        if ($state !== null) {
            $seat = $seat->{$state}();
        }

        return $seat->create(['offering_id' => $other ?? $this->course]);
    }
}
