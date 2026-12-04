<?php

namespace Tests\Feature;

use App\Models\AssessmentScore;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\BuildsLecturerGradebook;
use Tests\Support\BuildsScoreSheetCsv;
use Tests\TestCase;

class LecturerGradebookImportRejectionTest extends TestCase
{
    use BuildsLecturerGradebook;
    use BuildsScoreSheetCsv;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
    }

    public function test_an_unknown_matric_rejects_the_whole_file(): void
    {
        $fixture = $this->gradebookFixture();
        $sheet = $this->openGradebook($fixture['user'], $fixture['offering']->id)['sheet'];
        $rows = $this->exportedRows($sheet);
        $rows[0][3] = '9.5';
        $rows[1][1] = 'ACC/999';
        $before = AssessmentScore::count();

        $message = $this->refused($fixture['user'], $fixture['offering']->id, $sheet['headings'], $rows);

        $this->assertStringContainsString("no registered learner has the matric 'ACC/999'", $message);
        $this->assertSame($before, AssessmentScore::count());
    }

    public function test_a_matric_that_appears_twice_rejects_the_file(): void
    {
        $fixture = $this->gradebookFixture();
        $sheet = $this->openGradebook($fixture['user'], $fixture['offering']->id)['sheet'];
        $rows = $this->exportedRows($sheet);
        $rows[4] = $rows[0];
        $rows[0][3] = '9.5';
        $before = AssessmentScore::count();

        $message = $this->refused($fixture['user'], $fixture['offering']->id, $sheet['headings'], $rows);

        $this->assertStringContainsString("the matric 'ACC/001' appears more than once", $message);
        $this->assertSame($before, AssessmentScore::count());
    }

    public function test_a_value_above_the_maximum_is_refused(): void
    {
        $fixture = $this->gradebookFixture();
        $sheet = $this->openGradebook($fixture['user'], $fixture['offering']->id)['sheet'];
        $rows = $this->exportedRows($sheet);
        $rows[0][3] = '11';
        $before = AssessmentScore::count();

        $message = $this->refused($fixture['user'], $fixture['offering']->id, $sheet['headings'], $rows);

        $this->assertStringContainsString('the Participation value 11 is above the maximum of 10', $message);
        $this->assertSame($before, AssessmentScore::count());
    }

    public function test_a_change_to_a_non_direct_item_is_refused(): void
    {
        $fixture = $this->gradebookFixture();
        $sheet = $this->openGradebook($fixture['user'], $fixture['offering']->id)['sheet'];
        $rows = $this->exportedRows($sheet);
        $rows[0][2] = '12';
        $before = AssessmentScore::count();

        $message = $this->refused($fixture['user'], $fixture['offering']->id, $sheet['headings'], $rows);

        $this->assertStringContainsString('the Assignments and quizzes column does not accept direct scores', $message);
        $this->assertSame($before, AssessmentScore::count());
    }

    public function test_a_result_that_left_the_entered_stage_cannot_take_a_new_mark(): void
    {
        $fixture = $this->gradebookFixture();
        $sheet = $this->openGradebook($fixture['user'], $fixture['offering']->id)['sheet'];
        $rows = $this->exportedRows($sheet);
        $before = AssessmentScore::count();
        $moderation = $rows;
        $moderation[1][3] = '9';
        $approved = $rows;
        $approved[2][3] = '9';
        $published = $rows;
        $published[3][3] = '5';

        $moderationMessage = $this->refused($fixture['user'], $fixture['offering']->id, $sheet['headings'], $moderation);
        $approvedMessage = $this->refused($fixture['user'], $fixture['offering']->id, $sheet['headings'], $approved);
        $publishedMessage = $this->refused($fixture['user'], $fixture['offering']->id, $sheet['headings'], $published);

        $this->assertStringContainsString("Segun Adeyemi's result is already in moderation", $moderationMessage);
        $this->assertStringContainsString("Halima Bello's result is already approved", $approvedMessage);
        $this->assertStringContainsString("Emeka Obi's result is already published", $publishedMessage);
        $this->assertSame($before, AssessmentScore::count());
    }

    public function test_a_lecturer_not_allocated_to_the_course_cannot_import(): void
    {
        $fixture = $this->gradebookFixture();
        $sheet = $this->openGradebook($fixture['user'], $fixture['offering']->id)['sheet'];
        $before = AssessmentScore::count();

        $response = $this->uploadScoreSheet(
            $fixture['stranger'],
            $fixture['offering']->id,
            $this->scoreSheetCsv($sheet['headings'], $this->exportedRows($sheet)),
        );

        $response->assertForbidden();
        $this->assertSame($before, AssessmentScore::count());
    }

    /** @param list<string> $headings @param list<list<string>> $rows */
    private function refused(User $user, string $offering, array $headings, array $rows): string
    {
        $response = $this->uploadScoreSheet($user, $offering, $this->scoreSheetCsv($headings, $rows));
        $response->assertSessionHasErrors('sheet');

        return (string) $response->getSession()->get('errors')->first('sheet');
    }
}
