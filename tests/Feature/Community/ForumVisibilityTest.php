<?php

namespace Tests\Feature\Community;

use App\Enums\EnrolmentStatus;
use App\Models\Enrolment;
use App\Models\Forum;
use App\Models\GroupMember;
use App\Models\Offering;
use App\Models\StudyGroup;
use App\Models\TeachingAllocation;
use App\Models\User;
use App\Services\Community\CommunityAudience;
use Illuminate\Support\Facades\DB;

/**
 * Who may open a forum, now decided inside the read that lists them.
 *
 * The board, the learner's spaces pane and the communication desk used to fetch forums and then ask the policy for
 * every row, which cost several reads per forum and let a list disagree with the door behind it. The rule lives once
 * in CommunityAudience::visibleForums, so these tests hold it against the audience helpers it replaces, against the
 * team of another course that must not carry a learner through, and against the cost of reading it.
 */
final class ForumVisibilityTest extends CommunityTestCase
{
    private CommunityAudience $audience;

    protected function setUp(): void
    {
        parent::setUp();
        $this->audience = app(CommunityAudience::class);
        $this->forum('Course discussion');
    }

    public function test_a_learner_sees_the_course_forum_and_only_the_team_forum_they_hold_a_seat_in(): void
    {
        $this->teamWith('Ada', $this->seat($this->person('ada')));

        $this->assertSame(['Ada forum', 'Course discussion'], $this->titles($this->person('ada')));
        $this->assertSame(['Course discussion'], $this->titles($this->person('tunde')));
    }

    public function test_an_allocated_lecturer_opens_every_forum_of_the_course_they_teach(): void
    {
        $this->teamWith('Ada', $this->seat($this->person('ada')));

        $this->assertSame(['Ada forum', 'Course discussion'], $this->titles($this->person('lecturer')));
    }

    public function test_the_lecturer_door_needs_the_allocation_as_well_as_the_grant(): void
    {
        $this->teamWith('Ada', $this->seat($this->person('ada')));
        TeachingAllocation::where('offering_id', $this->course()->id)->delete();

        $this->assertSame([], $this->titles($this->person('lecturer')));
    }

    public function test_a_withdrawn_learner_is_shut_out_of_their_own_teams_forum(): void
    {
        $seat = $this->seat($this->person('ada'));
        $this->teamWith('Ada', $seat);
        Enrolment::whereKey($seat->id)->update(['status' => EnrolmentStatus::Withdrawn->value]);

        $this->assertSame([], $this->titles($this->person('ada')));
    }

    public function test_an_account_that_is_not_active_is_shut_out_of_the_forums_it_is_otherwise_on(): void
    {
        $this->teamWith('Ada', $this->seat($this->person('ada')));
        foreach (['ada', 'lecturer'] as $login) {
            $this->person($login)->forceFill(['status' => 'suspended'])->save();
        }

        $this->assertSame([], $this->titles($this->person('ada')));
        $this->assertSame([], $this->titles($this->person('lecturer')));
    }

    public function test_a_forum_bound_to_another_courses_team_stays_shut_to_a_learner_of_this_course(): void
    {
        $elsewhere = $this->seat($this->person('ada'), 'DEMO-CSC102-2026-1');
        $team = $this->team('Elsewhere', $elsewhere);
        $this->forum('Elsewhere forum', $elsewhere->offering_id, $team->id);
        // A learner of this course who sits on a team of another course holds no seat here.
        $this->forum('Borrowed forum', $this->course()->id, $team->id);
        $ada = $this->person('ada');

        $this->assertNotContains('Borrowed forum', $this->titles($ada));
        $this->assertContains('Elsewhere forum', $this->titles($ada), 'The team keeps the forum of its own course open.');
    }

    public function test_the_pushed_down_door_answers_the_audience_rule_row_for_row(): void
    {
        $this->teamWith('Ada', $this->seat($this->person('ada')));
        $this->teamWith('Tunde', $this->seat($this->person('tunde')));

        foreach ([$this->person('ada'), $this->person('tunde'), $this->person('lecturer'), User::factory()->create()] as $viewer) {
            $this->assertSame($this->ruleOf($viewer), $this->titles($viewer), "The door for {$viewer->email} drifted.");
        }
    }

    public function test_listing_the_forums_costs_one_read_however_many_forums_there_are(): void
    {
        $ada = $this->person('ada');
        $alone = $this->reads($ada);
        foreach (['Ada', 'Beta', 'Gamma', 'Delta', 'Epsilon'] as $name) {
            $this->teamWith($name, $this->seat($ada));
        }

        $crowded = $this->reads($ada);
        $this->assertSame($alone, $crowded, 'More forums must not mean more reads.');
        $this->assertSame(1, $crowded);
    }

    /** The rule as its two audience helpers state it, written without the pushed-down query. */
    private function ruleOf(User $viewer): array
    {
        return Forum::query()
            ->orderBy('title')
            ->orderBy('id')
            ->get()
            ->filter(fn (Forum $forum): bool => $this->audience->teachers($forum->offering_id)->whereKey($viewer->id)->exists()
                || $this->audience->learners($forum->offering_id, $forum->group_id)->whereKey($viewer->id)->exists())
            ->pluck('title')
            ->all();
    }

    /** @return list<string> */
    private function titles(User $viewer): array
    {
        return $this->audience
            ->visibleForums(Forum::query()->orderBy('title')->orderBy('id'), $viewer->id)
            ->pluck('title')
            ->all();
    }

    /** A team of the seat's offering, holding that seat. */
    private function team(string $name, Enrolment $seat): StudyGroup
    {
        $group = StudyGroup::forceCreate(['name' => "$name team", 'offering_id' => $seat->offering_id]);
        GroupMember::forceCreate(['group_id' => $group->id, 'enrolment_id' => $seat->id]);

        return $group;
    }

    /** The team above with the forum bound to it, in the same offering. */
    private function teamWith(string $name, Enrolment $seat): StudyGroup
    {
        $group = $this->team($name, $seat);
        $this->forum("$name forum", $seat->offering_id, $group->id);

        return $group;
    }

    private function forum(string $title, ?string $offering = null, ?string $group = null): Forum
    {
        return Forum::forceCreate([
            'title' => $title,
            'offering_id' => $offering ?? $this->course()->id,
            'group_id' => $group,
        ]);
    }

    /** The learner's registered seat on a course, the second one by external id. */
    private function seat(User $learner, string $external = 'DEMO-CSC101-2026-1'): Enrolment
    {
        return Enrolment::where('student_id', $learner->student->id)
            ->where('offering_id', $this->offering($external))
            ->where('status', EnrolmentStatus::Registered)
            ->sole();
    }

    private function offering(string $external): string
    {
        return Offering::where('external_offering_id', $external)->sole()->id;
    }

    private function reads(User $viewer): int
    {
        DB::enableQueryLog();
        DB::flushQueryLog();
        $this->titles($viewer);
        $reads = count(DB::getQueryLog());
        DB::disableQueryLog();

        return $reads;
    }
}
