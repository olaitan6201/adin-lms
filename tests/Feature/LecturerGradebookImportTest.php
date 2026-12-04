<?php

namespace Tests\Feature;

use App\Models\AssessmentScore;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\BuildsLecturerGradebook;
use Tests\Support\BuildsScoreSheetCsv;
use Tests\TestCase;

class LecturerGradebookImportTest extends TestCase
{
    use BuildsLecturerGradebook;
    use BuildsScoreSheetCsv;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
    }

    public function test_the_downloaded_sheet_round_trips_a_changed_mark(): void
    {
        $fixture = $this->gradebookFixture();
        $sheet = $this->openGradebook($fixture['user'], $fixture['offering']->id)['sheet'];
        $rows = $this->exportedRows($sheet);
        $rows[0][3] = '9.5';

        $response = $this->uploadScoreSheet(
            $fixture['user'],
            $fixture['offering']->id,
            $this->scoreSheetCsv($sheet['headings'], $rows),
        );

        $response->assertRedirect(route('lecturer.gradebook.show', ['offering' => $fixture['offering']->id]));
        $response->assertSessionHas('status', 'Imported 1 mark from the score sheet.');

        $score = AssessmentScore::where('item_id', $fixture['items']['participation']->id)
            ->where('enrolment_id', $fixture['learners']['entered']->id)
            ->latest('revision')
            ->firstOrFail();
        $this->assertSame(2, $score->revision);
        $this->assertSame('9.5', rtrim(rtrim((string) $score->points, '0'), '.'));
        $this->assertSame('Imported from the lecturer score sheet.', $score->reason);
        $this->assertSame($fixture['user']->id, $score->changed_by);
    }

    public function test_reuploading_the_downloaded_sheet_unchanged_changes_nothing(): void
    {
        $fixture = $this->gradebookFixture();
        $sheet = $this->openGradebook($fixture['user'], $fixture['offering']->id)['sheet'];
        $before = AssessmentScore::count();

        $response = $this->uploadScoreSheet(
            $fixture['user'],
            $fixture['offering']->id,
            $this->scoreSheetCsv($sheet['headings'], $this->exportedRows($sheet)),
        );

        $response->assertSessionHas('status', 'The score sheet had no new marks to import.');
        $this->assertSame($before, AssessmentScore::count());
    }

    public function test_blank_and_em_dash_cells_leave_the_recorded_mark_alone(): void
    {
        $fixture = $this->gradebookFixture();
        $sheet = $this->openGradebook($fixture['user'], $fixture['offering']->id)['sheet'];
        $rows = $this->exportedRows($sheet);
        $rows[0][3] = '';
        $rows[0][4] = '—';
        $before = AssessmentScore::count();

        $response = $this->uploadScoreSheet(
            $fixture['user'],
            $fixture['offering']->id,
            $this->scoreSheetCsv($sheet['headings'], $rows),
        );

        $response->assertSessionHas('status', 'The score sheet had no new marks to import.');
        $this->assertSame($before, AssessmentScore::count());
    }

    public function test_a_header_that_is_not_the_current_sheet_is_refused(): void
    {
        $fixture = $this->gradebookFixture();
        $sheet = $this->openGradebook($fixture['user'], $fixture['offering']->id)['sheet'];
        $headings = $sheet['headings'];
        $headings[2] = 'Assignments /20';
        $before = AssessmentScore::count();

        $response = $this->uploadScoreSheet(
            $fixture['user'],
            $fixture['offering']->id,
            $this->scoreSheetCsv($headings, $this->exportedRows($sheet)),
        );

        $response->assertSessionHasErrors('sheet');
        $this->assertStringContainsString(
            "not this course's score sheet",
            (string) $response->getSession()->get('errors')->first('sheet'),
        );
        $this->assertSame($before, AssessmentScore::count());
    }
}
