<?php

namespace Tests\Feature;

use App\Models\AssessmentScore;
use App\Models\Grade;
use App\Models\GradebookPublication;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\BuildsLecturerGradebook;
use Tests\TestCase;

class LecturerGradebookActionsTest extends TestCase
{
    use BuildsLecturerGradebook;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
    }

    public function test_a_lecturer_saves_a_score_from_the_sheet(): void
    {
        $fixture = $this->gradebookFixture();
        $score = $this->openGradebook($fixture['user'], $fixture['offering']->id)['sheet']['columns'][1]['score'];

        $this->actingAsLecturer($fixture['user'])->post($score, [
            'enrolment' => $fixture['learners']['entered']->id,
            'points' => '9',
            'reason' => 'Register recounted at the desk.',
        ])->assertRedirect();

        $latest = AssessmentScore::where('item_id', $fixture['items']['participation']->id)
            ->where('enrolment_id', $fixture['learners']['entered']->id)
            ->latest('revision')
            ->firstOrFail();
        $this->assertSame('9', rtrim(rtrim((string) $latest->points, '0'), '.'));
        $this->assertSame(2, $latest->revision);
        $this->assertSame('Register recounted at the desk.', $latest->reason);
    }

    public function test_another_lecturer_cannot_write_into_the_sheet(): void
    {
        $fixture = $this->gradebookFixture();
        $score = $this->openGradebook($fixture['user'], $fixture['offering']->id)['sheet']['columns'][1]['score'];

        $this->actingAsLecturer($fixture['stranger'])->post($score, [
            'enrolment' => $fixture['learners']['entered']->id,
            'points' => '9',
            'reason' => 'Not mine to mark.',
        ])->assertForbidden();

        $this->assertSame(1, AssessmentScore::where('item_id', $fixture['items']['participation']->id)
            ->where('enrolment_id', $fixture['learners']['entered']->id)
            ->count());
    }

    public function test_an_item_without_direct_scores_refuses_a_typed_mark(): void
    {
        $fixture = $this->gradebookFixture();

        $this->actingAsLecturer($fixture['user'])
            ->post('/lecturer/gradebook/'.$fixture['offering']->id.'/items/'.$fixture['items']['assignment']->id.'/score', [
                'enrolment' => $fixture['learners']['entered']->id,
                'points' => '9',
                'reason' => 'Bypassing the submission.',
            ])->assertStatus(422);
    }

    public function test_a_lecturer_cannot_change_a_result_that_left_the_entered_stage(): void
    {
        $fixture = $this->gradebookFixture();
        $url = '/lecturer/gradebook/'.$fixture['offering']->id.'/items/'.$fixture['items']['participation']->id.'/score';

        foreach (['moderation', 'approved', 'published'] as $key) {
            $this->actingAsLecturer($fixture['user'])->post($url, [
                'enrolment' => $fixture['learners'][$key]->id,
                'points' => '9',
                'reason' => 'Late recount.',
            ])->assertStatus(409);
        }

        $this->assertSame(0, AssessmentScore::where('item_id', $fixture['items']['participation']->id)
            ->where('enrolment_id', $fixture['learners']['moderation']->id)
            ->count());
        $this->assertSame(2, AssessmentScore::where('item_id', $fixture['items']['participation']->id)
            ->where('enrolment_id', $fixture['learners']['approved']->id)
            ->count());
        $this->assertSame(0, AssessmentScore::where('item_id', $fixture['items']['participation']->id)
            ->where('enrolment_id', $fixture['learners']['published']->id)
            ->count());
    }

    public function test_saving_the_sheet_moves_complete_entries_into_moderation(): void
    {
        $fixture = $this->gradebookFixture();
        $partial = $this->gradebookLearner($fixture['offering'], 'Bola Ade', 'ACC/005');
        $this->gradebookMark($fixture['items']['participation'], $partial, '5', $fixture['user'], 'Partial register.');

        $this->actingAsLecturer($fixture['user'])
            ->post('/lecturer/gradebook/'.$fixture['offering']->id.'/save')
            ->assertRedirect(route('lecturer.gradebook.show', ['offering' => $fixture['offering']->id]))
            ->assertSessionHas('status', 'Saved the score sheet. 1 result is now in moderation.');

        $grade = Grade::where('enrolment_id', $fixture['learners']['entered']->id)->sole();
        $this->assertSame(1, $grade->revision);
        $this->assertSame('pending', $grade->moderation_status->value);
        $this->assertSame(0, Grade::where('enrolment_id', $partial->id)->count());
        $this->assertSame(1, Grade::where('enrolment_id', $fixture['learners']['moderation']->id)->count());
        $this->assertSame(1, Grade::where('enrolment_id', $fixture['learners']['approved']->id)->count());
        $this->assertSame(1, Grade::where('enrolment_id', $fixture['learners']['published']->id)->count());

        $sheet = $this->openGradebook($fixture['user'], $fixture['offering']->id)['sheet'];
        $this->assertSame(['awaiting' => 1, 'entered' => 0, 'moderation' => 2, 'approved' => 1, 'published' => 1], $sheet['counts']);
    }

    public function test_computing_the_result_moves_the_learner_into_moderation(): void
    {
        $fixture = $this->gradebookFixture();
        $compute = $this->openGradebook($fixture['user'], $fixture['offering']->id)['sheet']['rows'][0]['compute'];

        $this->actingAsLecturer($fixture['user'])->post($compute)->assertRedirect();

        $grade = Grade::where('enrolment_id', $fixture['learners']['entered']->id)->sole();
        $this->assertSame(1, $grade->revision);
        $this->assertSame('pending', $grade->moderation_status->value);

        $sheet = $this->openGradebook($fixture['user'], $fixture['offering']->id)['sheet'];
        $this->assertSame(['awaiting' => 0, 'entered' => 0, 'moderation' => 2, 'approved' => 1, 'published' => 1], $sheet['counts']);
    }

    public function test_an_examination_officer_lecturer_publishes_the_approved_sheet(): void
    {
        $fixture = $this->gradebookFixture();
        $officer = $this->grantExaminationsOffice($fixture['user']);

        $this->actingAsLecturer($officer)->post('/gradebooks/'.$fixture['book']->id.'/compute/'.$fixture['learners']['entered']->id)
            ->assertRedirect();
        foreach (['entered', 'moderation'] as $key) {
            $grade = Grade::where('enrolment_id', $fixture['learners'][$key]->id)->latest('revision')->sole();
            $this->actingAsLecturer($officer)->post('/grades/'.$grade->id.'/review', [
                'decision' => 'approve',
                'reason' => 'Checked against the register.',
            ])->assertRedirect();
        }

        $this->assertTrue($this->openGradebook($officer, $fixture['offering']->id)['capabilities']['publish']);
        $this->actingAsLecturer($officer)
            ->post('/lecturer/gradebook/'.$fixture['offering']->id.'/publish')
            ->assertRedirect(route('lecturer.gradebook.show', ['offering' => $fixture['offering']->id]));

        $publication = GradebookPublication::sole();
        $this->assertSame(1, $publication->version);
        $this->assertSame(3, $publication->results);
        foreach ($fixture['learners'] as $learner) {
            $this->assertNotNull(Grade::where('enrolment_id', $learner->id)->latest('revision')->sole()->published_at);
        }
    }

    public function test_a_plain_lecturer_cannot_publish(): void
    {
        $fixture = $this->gradebookFixture();

        $this->actingAsLecturer($fixture['user'])
            ->post('/lecturer/gradebook/'.$fixture['offering']->id.'/publish')
            ->assertForbidden();

        $this->assertSame(0, GradebookPublication::count());
    }
}
