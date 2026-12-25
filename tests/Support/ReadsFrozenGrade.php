<?php

namespace Tests\Support;

use App\Models\AssessmentItem;
use App\Models\Grade;
use App\Models\GradeInput;
use Brick\Math\BigDecimal;

/**
 * Reads the result a gradebook froze, from the side the learner never sees. Use inside a class that extends
 * Tests\Feature\Assessment\AssessmentCase, which supplies the taught offering and its enrolled member.
 */
trait ReadsFrozenGrade
{
    /**
     * The percentage, band and evidence the policy owes this book — with the scoring row the result was
     * frozen from, the weight it was carried at and the maximum it was measured against.
     */
    protected function assertFrozenGrade(
        AssessmentItem $item,
        string $percent,
        string $band,
        string $maximum,
        string $scoreId,
        string $weight = '100',
    ): void {
        $this->post("/gradebooks/{$item->gradebook_id}/compute/{$this->member->id}")->assertRedirect();
        $result = Grade::sole();
        $this->assertTrue(
            BigDecimal::of((string) $result->total_percent)->isEqualTo($percent),
            "Expected $percent on the ledger, read {$result->total_percent}.",
        );
        $this->assertSame($band, $result->grade);
        $input = GradeInput::sole();
        $this->assertSame($scoreId, $input->score_id, 'The result was frozen from something other than the mark.');
        $this->assertTrue(BigDecimal::of((string) $input->applied_weight)->isEqualTo($weight));
        $this->assertTrue(BigDecimal::of((string) $input->maximum_score)->isEqualTo($maximum));
    }
}
