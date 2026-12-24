<?php

namespace Tests\Feature\Assessment;

use App\Models\Assignment;
use App\Models\SubmissionVersion;
use App\Services\Assessment\PeerReviewDesk;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Tests\Support\BuildsPeerReview;

/**
 * What the staff peer-review desk costs to read, and which rows it reads.
 *
 * The desk shows one script per submission — the newest revision — with its authors, its files, its bookings and
 * the peer figure. Reading it a script at a time made the page cost grow with the cohort, and left the row the desk
 * displayed dependent on the order the version ledger happened to come back in.
 */
final class PeerReviewDeskBoundsTest extends ScoredAssignmentCase
{
    use BuildsPeerReview;

    protected function setUp(): void
    {
        parent::setUp();
        Queue::fake();
        $this->servePeerReviews();
    }

    public function test_the_desk_shows_the_newest_revision_of_each_script_once(): void
    {
        $fixture = $this->scoredAssignment();
        $assignment = $fixture['assignment'];
        $this->enrolScripts($assignment, 3);
        $this->as($this->member->student->user)
            ->post("/assignments/$assignment->id", ['body' => 'Second answer, the one a peer reads.'])
            ->assertSessionHasNoErrors();

        $rows = $this->desk($assignment)['rows'];
        $newest = SubmissionVersion::where('submission_id', $fixture['version']->submission_id)
            ->latest('revision')
            ->firstOrFail();

        $this->assertSame(SubmissionVersion::distinct()->count('submission_id'), count($rows));
        $this->assertSame(2, collect($rows)->firstWhere('version', $newest->id)['revision']);
        $this->assertNull(collect($rows)->firstWhere('version', $fixture['version']->id));
    }

    public function test_the_desk_asks_the_database_for_the_newest_script_and_does_not_grow_with_the_cohort(): void
    {
        $fixture = $this->scoredAssignment();
        $assignment = $fixture['assignment'];
        $this->enrolScripts($assignment, 3);
        $this->planPeerReview($assignment);
        $this->pairPeers($assignment);
        $three = $this->measure($assignment);

        $this->enrolScripts($assignment, 9);
        $nine = $this->measure($assignment);

        $this->assertStringContainsString('row_number()', $three['versions']);
        $this->assertSame($three['reads'], $nine['reads'], 'Each further script must add queries to no desk read.');
    }

    /**
     * The desk read on its own, with the version query it issued and how many queries it cost. The page around it
     * reads other records too, so the bound is placed on the desk rather than on the whole response.
     *
     * @return array{reads: int, versions: string}
     */
    private function measure(Assignment $assignment): array
    {
        DB::enableQueryLog();
        DB::flushQueryLog();
        app(PeerReviewDesk::class)->read($assignment);
        $queries = collect(DB::getQueryLog())->pluck('query');
        DB::disableQueryLog();

        return [
            'reads' => $queries->count(),
            'versions' => (string) $queries->first(fn (string $query): bool => str_contains($query, 'submission_versions')
                && str_contains($query, 'row_number()')),
        ];
    }

    /** @return array{peer: array<string, mixed>, counts: array<string, int>, rows: list<array<string, mixed>>} */
    private function desk(Assignment $assignment): array
    {
        return $this->as($this->marker)
            ->get($this->peerDeskUrl($assignment))
            ->assertOk()
            ->viewData('page')['props']['desk'];
    }
}
