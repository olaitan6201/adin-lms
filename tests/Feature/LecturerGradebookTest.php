<?php

namespace Tests\Feature;

use App\Models\Offering;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\BuildsLecturerGradebook;
use Tests\TestCase;

class LecturerGradebookTest extends TestCase
{
    use BuildsLecturerGradebook;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
    }

    public function test_guests_are_redirected_and_non_lecturers_are_forbidden(): void
    {
        $fixture = $this->gradebookFixture();
        $outsider = User::factory()->create();

        $this->get('/lecturer/gradebook/'.$fixture['offering']->id)->assertRedirect(route('login'));
        $this->withSession(['security.mfa_user' => $outsider->id])
            ->actingAs($outsider)
            ->get('/lecturer/gradebook/'.$fixture['offering']->id)
            ->assertForbidden();
    }

    public function test_the_bare_gradebook_path_returns_to_the_course_list(): void
    {
        $fixture = $this->gradebookFixture();

        $this->withSession(['security.mfa_user' => $fixture['user']->id])
            ->actingAs($fixture['user']->fresh())
            ->get('/lecturer/gradebook')
            ->assertRedirect('/lecturer/courses');
    }

    public function test_the_desk_opens_only_the_lecturers_own_offering(): void
    {
        $fixture = $this->gradebookFixture();
        $foreign = Offering::query()->whereKey($fixture['foreign']->id)->firstOrFail();
        $this->withSession(['security.mfa_user' => $fixture['user']->id])
            ->actingAs($fixture['user']->fresh())
            ->get('/lecturer/gradebook/'.$foreign->id)
            ->assertForbidden();
    }

    public function test_the_score_sheet_reads_the_offering_marks_and_stages(): void
    {
        $fixture = $this->gradebookFixture();
        $data = $this->openGradebook($fixture['user'], $fixture['offering']->id);
        $sheet = $data['sheet'];

        $this->assertSame('/lecturer/courses/'.$fixture['offering']->id, $data['workspace']);
        $this->assertSame('ACC302', $data['course']['code']);
        $this->assertSame('ACC302 · Financial Accounting', $data['course']['label']);
        $this->assertSame('2026/2027', $data['course']['session']);
        $this->assertSame('Semester 1', $data['course']['semester']);
        $this->assertSame('ACC302 · assignments and quizzes, participation, mid-term, practical and final', $sheet['subtitle']);
        $this->assertSame(
            ['Assign. /20', 'Partic. /10', 'Mid /20', 'Practi. /10', 'Final /40'],
            array_map(fn (array $column): string => $column['short'].' /'.$column['maximum'], $sheet['columns']),
        );
        $this->assertSame([false, true, true, true, false], array_column($sheet['columns'], 'direct'));
        $this->assertSame(
            ['Entered', 'In moderation', 'Approved', 'Published'],
            array_column($sheet['rows'], 'stageLabel'),
        );
        $this->assertSame(['Ifeoma Nwosu', 'Segun Adeyemi', 'Halima Bello', 'Emeka Obi'], array_column($sheet['rows'], 'student'));
        $this->assertSame([null, '67.5', '78', '81'], array_column($sheet['rows'], 'total'));
        $this->assertSame([null, 'B', 'A', 'A'], array_column($sheet['rows'], 'grade'));
        $this->assertSame(['slate', 'amber', 'sky', 'emerald'], array_column($sheet['rows'], 'stageTone'));
        $this->assertSame(['awaiting' => 0, 'entered' => 1, 'moderation' => 1, 'approved' => 1, 'published' => 1], $sheet['counts']);
    }

    public function test_cells_and_endpoints_are_only_offered_where_the_domain_accepts_them(): void
    {
        $fixture = $this->gradebookFixture();
        $data = $this->openGradebook($fixture['user'], $fixture['offering']->id);
        $rows = $data['sheet']['rows'];
        $itemId = $fixture['items']['participation']->id;

        $this->assertSame('/lecturer/gradebook/'.$fixture['offering']->id.'/items/'.$itemId.'/score', $data['sheet']['columns'][1]['score']);
        $this->assertNull($data['sheet']['columns'][0]['score']);
        $this->assertSame('/gradebooks/'.$fixture['book']->id.'/compute/'.$fixture['learners']['entered']->id, $rows[0]['compute']);
        $this->assertNull($rows[1]['compute']);
        $this->assertNull($rows[2]['compute']);
        $this->assertNull($rows[3]['compute']);
        $this->assertSame([false, true, true, true, false], array_column($rows[0]['marks'], 'editable'));
        foreach ([$rows[1], $rows[2], $rows[3]] as $locked) {
            $this->assertSame([false, false, false, false, false], array_column($locked['marks'], 'editable'));
        }
    }

    public function test_a_learner_without_every_mark_is_awaiting_a_result(): void
    {
        $fixture = $this->gradebookFixture();
        $partial = $this->gradebookLearner($fixture['offering'], 'Bola Ade', 'ACC/005');
        $this->gradebookMark($fixture['items']['participation'], $partial, '5', $fixture['user'], 'Partial register.');

        $sheet = $this->openGradebook($fixture['user'], $fixture['offering']->id)['sheet'];
        $row = collect($sheet['rows'])->firstWhere('matric', 'ACC/005');

        $this->assertSame('awaiting', $row['stage']);
        $this->assertSame('Awaiting result', $row['stageLabel']);
        $this->assertSame(['awaiting' => 1, 'entered' => 1, 'moderation' => 1, 'approved' => 1, 'published' => 1], $sheet['counts']);
    }
}
