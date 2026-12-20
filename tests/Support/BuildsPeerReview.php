<?php

namespace Tests\Support;

use App\Models\Assignment;
use App\Models\Enrolment;
use App\Models\GroupMember;
use App\Models\StudyGroup;
use App\Models\SubmissionReview;
use App\Models\SubmissionVersion;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;

/**
 * The peer review doors: the settings plan, the pairing run, and enough handed-in work to pair.
 * Use inside a class extending Tests\Feature\Assessment\ScoredAssignmentCase, which supplies the offering,
 * the marker, the learner ($this->member) and the hand-in that the first script comes from.
 */
trait BuildsPeerReview
{
    /**
     * The integrator registers this module beside the other route files in bootstrap/app.php. Until that one line
     * lands, each suite loads it itself so the HTTP boundary the tests answer to is the real one.
     */
    protected function servePeerReviews(): void
    {
        Route::middleware('web')->group(base_path('routes/web/peer-review.php'));
    }

    /** The catalogue course the offering's curriculum record points at, whose code both desks print. */
    protected function courseId(): string
    {
        return (string) DB::table('curriculum_courses')->where('id', $this->offering->curriculum_course_id)->value('course_id');
    }

    protected function peerDeskUrl(Assignment $assignment): string
    {
        return '/assignments/'.$assignment->id.'/peer-review';
    }

    /**
     * @param  array<string, mixed>  $extra
     */
    protected function planPeerReview(Assignment $assignment, array $extra = []): void
    {
        $this->as($this->marker)->post($this->peerDeskUrl($assignment), array_merge([
            'peer_review_enabled' => 1,
            'peer_review_reviewers' => 2,
            'peer_review_blind' => 1,
            'peer_review_influence' => 'advisory',
        ], $extra))->assertSessionHasNoErrors()->assertRedirect();
    }

    protected function withdrawPeerReview(Assignment $assignment): void
    {
        $this->as($this->marker)->post($this->peerDeskUrl($assignment), [
            'peer_review_enabled' => 0,
        ])->assertSessionHasNoErrors()->assertRedirect();
    }

    protected function pairPeers(Assignment $assignment): void
    {
        $this->as($this->marker)->post($this->peerDeskUrl($assignment).'/assign')
            ->assertSessionHasNoErrors()->assertRedirect()->assertSessionHas('status');
    }

    /**
     * Fill the roster until it can carry the plan, handing in once for each new learner. The fixture's own learner
     * has already submitted, so only the newcomers are written to.
     *
     * @return list<Enrolment> every party the pairing may book, the fixture's learner first
     */
    protected function enrolScripts(Assignment $assignment, int $size): array
    {
        $roster = [$this->member];

        while (count($roster) < $size) {
            $roster[] = Enrolment::factory()->create(['offering_id' => $this->offering->id]);
        }

        foreach (array_slice($roster, 1) as $learner) {
            $this->as($learner->student->user)->post("/assignments/$assignment->id", [
                'body' => 'Work handed in for a peer to read.',
            ])->assertSessionHasNoErrors()->assertRedirect();
        }

        return $roster;
    }

    /**
     * @return list<array{group: StudyGroup, members: list<Enrolment>}>
     */
    protected function studyTeams(int $size): array
    {
        $teams = [];

        for ($index = 0; $index < $size; $index++) {
            $group = StudyGroup::forceCreate([
                'offering_id' => $this->offering->id,
                'name' => 'Team '.chr(ord('A') + $index),
            ]);
            $members = [];

            for ($position = 0; $position < 2; $position++) {
                $member = Enrolment::factory()->create(['offering_id' => $this->offering->id]);
                GroupMember::forceCreate(['group_id' => $group->id, 'enrolment_id' => $member->id]);
                $members[] = $member;
            }

            $teams[] = ['group' => $group, 'members' => $members];
        }

        return $teams;
    }

    /**
     * @param  array{group: StudyGroup, members: list<Enrolment>}  $team
     */
    protected function handInTeam(Assignment $assignment, array $team): void
    {
        $this->as($team['members'][0]->student->user)->post("/assignments/$assignment->id", [
            'body' => 'One argument written by the whole team.',
            'group_id' => $team['group']->id,
        ])->assertSessionHasNoErrors()->assertRedirect();
    }

    /**
     * The newest revision of every script handed in, ordered by submission the way the pairing and the desk order
     * it, so a row index in a test names the same script the desk renders.
     *
     * @return list<SubmissionVersion>
     */
    protected function peerScripts(Assignment $assignment): array
    {
        return SubmissionVersion::whereHas('submission', fn ($q) => $q->where('assignment_id', $assignment->id))
            ->with('submission')
            ->orderByDesc('revision')
            ->get()
            ->unique('submission_id')
            ->sortBy(fn (SubmissionVersion $version): string => (string) $version->submission_id)
            ->values()
            ->all();
    }

    /** The script a learner last stood behind, which is the one a reviewer is booked against. */
    protected function newestScript(SubmissionVersion $version): SubmissionVersion
    {
        return SubmissionVersion::where('submission_id', $version->submission_id)
            ->orderByDesc('revision')
            ->firstOrFail();
    }

    /** A wall-clock stamp the settings door accepts in a datetime-local field. */
    protected function peerStamp(int $hours): string
    {
        return now()->addHours($hours)->format('Y-m-d H:i:s');
    }

    /**
     * A booking written straight to the table, for the case the pairing is not supposed to produce but the write
     * still has to survive.
     */
    protected function bookReview(SubmissionVersion $version, string $enrolment, int $alias = 1): SubmissionReview
    {
        return SubmissionReview::forceCreate([
            'assignment_id' => $version->submission->assignment_id,
            'submission_version_id' => $version->id,
            'reviewer_enrolment_id' => $enrolment,
            'alias' => $alias,
            'state' => 'assigned',
            'assigned_at' => now(),
        ]);
    }
}
