<?php

namespace Tests\Feature\Admin;

use App\Models\AssessmentItem;
use App\Models\Assignment;
use App\Models\SubmissionVersion;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Feature\Assessment\AssessmentCase;
use Tests\Support\BuildsAssignmentDesk;
use Tests\Support\QueryLog;

/**
 * What the marking queue costs to read.
 *
 * The queue shows one version per submission and the newest mark against it, so every superseded version body and
 * every older score revision the ledger has kept is work the desk throws away. These cases hold the reads to the
 * rows they actually show.
 */
final class AssignmentQueueBoundsTest extends AssessmentCase
{
    use BuildsAssignmentDesk;
    use RefreshDatabase;

    public function test_the_queue_shows_the_newest_version_and_mark_of_an_editable_submission(): void
    {
        $assignment = $this->editableAssignment();
        $this->submit($assignment);
        $this->as($this->member->student->user)
            ->post("/assignments/{$assignment->id}", ['body' => 'Second answer.'])
            ->assertSessionHasNoErrors();
        $newest = SubmissionVersion::latest('revision')->firstOrFail();

        $this->as($this->officer)->post("/admin/assignments/versions/{$newest->id}/mark", [
            'points' => '9',
            'reason' => 'Marked from the queue',
            'release' => 1,
        ])->assertSessionHasNoErrors();

        $this->as($this->officer)->get('/admin/assignments')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->has('queue', 1)
                ->where('queue.0.id', $newest->id)
                ->where('queue.0.attempt', 2)
                ->where('queue.0.attempts', 2)
                ->where('queue.0.body', 'Second answer.')
                ->where('queue.0.status', 'marked')
                ->where('queue.0.score', 9));
    }

    public function test_the_queue_asks_the_database_for_the_newest_rows_rather_than_the_whole_ledger(): void
    {
        $assignment = $this->editableAssignment();
        $this->submit($assignment);
        $this->as($this->member->student->user)
            ->post("/assignments/{$assignment->id}", ['body' => 'Second answer.'])
            ->assertSessionHasNoErrors();

        DB::enableQueryLog();
        $this->as($this->officer)->get('/admin/assignments')->assertOk();
        $queries = collect(QueryLog::reads());
        DB::disableQueryLog();

        // A read that groups the version and score ledgers and joins back to the maximum revision hands the desk
        // the rows it shows; a read that selects every revision to pick the newest in PHP carries the superseded
        // bodies and marks along with it.
        $this->assertNotSame('', $this->crowned($queries, 'submission_versions'));
        $this->assertNotSame('', $this->crowned($queries, 'assessment_scores'));
        $this->assertStringContainsString('group by', $this->crowned($queries, 'submission_versions'));
    }

    private function editableAssignment(): Assignment
    {
        $this->makeBook([['title' => 'Essay', 'kind' => 'assignment']]);
        $item = AssessmentItem::firstOrFail();
        $this->as($this->marker)->post("/assessment-items/{$item->id}/assignment", [
            'instructions' => 'Answer the question.',
            'opens_at' => now()->subHour(),
            'due_at' => now()->addHour(),
            'closes_at' => now()->addDay(),
            'formats' => ['txt'],
            'max_bytes' => 1000,
            'editable' => 1,
        ])->assertSessionHasNoErrors();

        return Assignment::firstOrFail();
    }

    /**
     * The read of one ledger that asks the database for its newest revision, or an empty string when the desk
     * fetched the whole ledger instead.
     *
     * @param  Collection<int, string>  $queries
     */
    private function crowned(Collection $queries, string $table): string
    {
        return (string) $queries->first(fn (string $query): bool => str_contains($query, "from \"{$table}\"")
            && str_contains($query, 'max(revision)'));
    }
}
