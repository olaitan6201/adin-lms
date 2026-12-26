<?php

namespace Tests\Feature\Assessment;

use App\Models\Assignment;
use App\Models\Enrolment;
use App\Services\Assessment\AssignmentScriptRows;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Support\BuildsAssignmentDesk;
use Tests\Support\QueryLog;

/**
 * What the assignment desk costs to read, and which mark revision it puts first.
 *
 * The rows used to be assembled a script at a time, so the page grew by four reads for every learner who handed in,
 * and the mark revision a learner was quoted came out of whatever order the revision trail happened to arrive in.
 */
final class AssignmentRowsBoundsTest extends AssessmentCase
{
    use BuildsAssignmentDesk;

    public function test_the_desk_reads_a_cohort_once_rather_than_reading_each_script_again(): void
    {
        $assignment = $this->configuredAssignment();
        $this->handIn($assignment, 3);
        $three = $this->measure($assignment);
        $this->handIn($assignment, 6);
        $nine = $this->measure($assignment);

        $this->assertSame(3, $three['scripts']);
        $this->assertSame(9, $nine['scripts']);
        $this->assertSame($three['reads'], $nine['reads'], 'A further script must add no read to the desk.');
        // One read carrying every script's key, and the revision trail ordered by the database rather than PHP.
        $this->assertMatchesRegularExpression('/where "submission_version_id" in \((\?, ){8}\?\)/', $nine['marks']);
        $this->assertStringContainsString('order by "revision" desc', $nine['marks']);
    }

    public function test_the_newest_score_revision_leads_the_marker_and_is_the_sentence_the_learner_is_shown(): void
    {
        $assignment = $this->configuredAssignment();
        $version = $this->submit($assignment);
        $this->as($this->marker)->post("/submission-versions/$version->id/marks", [
            'points' => '8', 'reason' => 'Guide', 'feedback' => 'First look', 'release' => 1,
        ])->assertSessionHasNoErrors();
        $this->remark($version->id, 'Second look');

        $marks = $this->rows($assignment, true)->first()['scores'];
        $this->assertSame([2, 1], $marks->pluck('revision')->all());
        $this->assertSame('Second look', $this->rows($assignment, false, $this->member->id)->first()['feedback']);
    }

    /** A second score revision written the way the ledger stores one, so the desk has a trail to order. */
    private function remark(string $version, string $feedback): void
    {
        $first = (array) DB::table('assessment_scores')->where('submission_version_id', $version)->sole();
        unset($first['id']);
        DB::table('assessment_scores')->insert([
            'id' => (string) Str::uuid7(),
            'revision' => 2,
            'feedback' => $feedback,
            'released_at' => now(),
        ] + $first);
    }

    /** @return Collection<int, array<string, mixed>> */
    private function rows(Assignment $assignment, bool $marker, ?string $learner = null): Collection
    {
        return app(AssignmentScriptRows::class)->read($assignment, $marker, $learner);
    }

    /**
     * The desk read on its own: how many reads it cost, how many scripts it listed and the statement it used for the
     * marks. The page around it reads the roster and the references too, so the bound sits on the row build.
     *
     * @return array{reads: int, scripts: int, marks: string}
     */
    private function measure(Assignment $assignment): array
    {
        DB::enableQueryLog();
        DB::flushQueryLog();
        $rows = $this->rows($assignment, true);
        $queries = collect(QueryLog::reads());
        DB::disableQueryLog();

        return [
            'reads' => $queries->count(),
            'scripts' => $rows->count(),
            'marks' => (string) $queries->first(fn (string $query): bool => str_contains($query, 'from "assessment_scores"')),
        ];
    }

    private function handIn(Assignment $assignment, int $count): void
    {
        foreach (range(1, $count) as $ignored) {
            $learner = Enrolment::factory()->create(['offering_id' => $this->offering->id]);
            $this->as($learner->student->user)
                ->post("/assignments/$assignment->id", ['body' => 'A short answer.'])
                ->assertSessionHasNoErrors();
        }
    }
}
