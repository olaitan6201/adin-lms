<?php

namespace Tests\Feature\Assessment;

use App\Enums\Assessment\ModerationStatus;
use App\Models\AssessmentItem;
use App\Models\AssessmentScore;
use App\Models\Grade;
use App\Models\Gradebook;
use App\Services\Assessment\DeskPoints;
use Illuminate\Database\QueryException;
use Tests\Support\BuildsGradebookRecords;

/**
 * The two bounds the schema holds beneath the services that already refuse them.
 *
 * `ScoreLedger` aborts on a negative mark and `GradeCalculation` only totals weights that come to a hundred, so no
 * door in the application writes an impossible row. These assertions are about the row beneath that door: a writer
 * that arrives without the service — a restore, a future path nobody has thought of — meets the same refusal in the
 * engine, which is the only place an invariant survives once there is more than one way in. Each case also writes
 * the value the service would have accepted, so a rule that refused everything would not pass here.
 */
class ScoreBoundsTest extends AssessmentCase
{
    use BuildsGradebookRecords;

    public function test_the_ledger_refuses_a_negative_mark_written_below_the_service(): void
    {
        $this->as($this->marker)->post($this->desk, $this->components())->assertSessionHasNoErrors();
        $item = AssessmentItem::firstOrFail();
        $this->gradebookMark($item, $this->member, '80', $this->marker, 'Marked from the submission');
        $this->assertSame('80', DeskPoints::show((string) AssessmentScore::sole()->points));

        $this->expectException(QueryException::class);
        $this->gradebookMark($item, $this->member, '-0.5', $this->marker, 'Written past the service');
    }

    public function test_a_result_refuses_a_total_outside_the_institutional_scale(): void
    {
        $this->as($this->marker)->post($this->desk, $this->components())->assertSessionHasNoErrors();
        $policy = Gradebook::firstOrFail()->policy;
        $this->gradebookResult($this->member, $policy, '95.25', 'A', ModerationStatus::Approved);
        $this->assertSame('95.25', DeskPoints::show((string) Grade::sole()->total_percent));

        $this->expectException(QueryException::class);
        $this->gradebookResult($this->member, $policy, '120', 'A', ModerationStatus::Approved);
    }
}
