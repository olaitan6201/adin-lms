<?php

namespace Tests\Feature\Assessment;

use App\Models\Enrolment;
use App\Models\Grade;
use App\Models\Gradebook;
use Database\Seeders\DemoResultRelease;
use Inertia\Testing\AssertableInertia as Page;

/**
 * The demo campus freezes a result through the desks instead of writing a percentage onto a row: a mark on
 * every record the sheet carries, the lecturer's calculation, then the officer's approval and release. These
 * are the two sections the moderation screen reads them into, and the ones the plain-percentage fixture left
 * empty.
 */
final class DemoResultReleaseTest extends AssessmentCase
{
    /** A two-record sheet on two different maxima, so one ratio has to be read against each record. */
    private const RECORDS = [
        ['title' => 'Continuous work', 'kind' => 'manual', 'weight' => '50', 'maximum' => '10'],
        ['title' => 'Endgame paper', 'kind' => 'exam', 'weight' => '50', 'maximum' => '20'],
    ];

    public function test_a_released_demo_result_shows_the_marks_it_was_calculated_from(): void
    {
        $this->makeBook(self::RECORDS);
        $this->results()->release($this->sheet(), $this->member, $this->marker, $this->officer, 70);
        $grade = Grade::sole();

        $this->as($this->officer)->get("/grades/$grade->id/evidence")->assertOk()->assertInertia(fn (Page $p) => $p
            ->component('Assessments/Moderation')
            ->where('grade.total_percent', '70')
            ->where('grade.moderation_status', 'approved')
            ->has('grade.published_at')
            ->has('inputs', 2)
            ->where('inputs.0.item', 'Continuous work')
            ->where('inputs.0.points', '7')
            ->where('inputs.0.score_revision', 1)
            ->where('inputs.1.item', 'Endgame paper')
            ->where('inputs.1.points', '14')
            ->where('inputs.1.reason', 'Mark recorded against the demo sheet.')
            ->has('history', 3)
            ->where('history.0.action', 'grade.calculated')
            ->where('history.0.actor', $this->marker->full_name)
            ->where('history.1.action', 'grade.approve')
            ->where('history.1.reason', 'Checked against the rubric and the scale pinned for the admission set.')
            ->where('history.2.action', 'grade.publish')
            ->where('history.2.actor', $this->officer->full_name));
    }

    public function test_the_correction_round_leaves_the_sent_back_revision_unreleased(): void
    {
        $this->makeBook(self::RECORDS);
        $this->results()->releaseAfterCorrection($this->sheet(), $this->member, $this->marker, $this->officer, 70, 50);
        $asked = Grade::where('revision', 1)->sole();
        $revised = Grade::where('revision', 2)->sole();
        $evidence = "/grades/$asked->id/evidence";

        $this->as($this->officer)->get($evidence)->assertOk()->assertInertia(fn (Page $p) => $p
            ->where('superseded', true)
            ->where('grade.moderation_status', 'correction_requested')
            ->whereNull('grade.published_at')
            ->where('inputs.0.points', '7')
            ->where('inputs.1.points', '14')
            ->has('history', 2)
            ->where('history.1.action', 'grade.correct')
            ->where('history.1.actor', $this->officer->full_name)
            ->where('history.1.reason', 'Re-mark the records against the guide before this result goes out.'));

        $this->as($this->officer)->get("/grades/$revised->id/evidence")->assertOk()->assertInertia(fn (Page $p) => $p
            ->where('superseded', false)
            ->where('grade.total_percent', '50')
            ->where('grade.grade', 'C')
            ->where('inputs.0.points', '5')
            ->where('inputs.0.score_revision', 2)
            ->where('inputs.1.points', '10')
            ->where('history.1.reason', 'Checked against the rubric and the scale pinned for the admission set.')
            ->where('history.2.action', 'grade.publish'));
    }

    public function test_a_reseed_only_leaves_alone_a_result_frozen_from_marks(): void
    {
        $this->makeBook(self::RECORDS);
        $release = $this->results();
        $this->assertFalse($release->calculated($this->member));

        $legacy = Enrolment::factory()->create(['offering_id' => $this->offering->id]);
        Grade::forceCreate([
            'enrolment_id' => $legacy->id,
            'policy_id' => $this->sheet()->policy_id,
            'revision' => 1,
            'total_percent' => '64.00000000',
            'grade' => 'B',
        ]);

        $this->assertFalse($release->calculated($legacy));
        $release->release($this->sheet(), $this->member, $this->marker, $this->officer, 60);
        $this->assertTrue($release->calculated($this->member));
    }

    private function results(): DemoResultRelease
    {
        return app(DemoResultRelease::class);
    }

    private function sheet(): Gradebook
    {
        return Gradebook::where('offering_id', $this->offering->id)->sole();
    }
}
