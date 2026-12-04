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
            ->post('/assessment-items/'.$fixture['items']['assignment']->id.'/score', [
                'enrolment' => $fixture['learners']['entered']->id,
                'points' => '9',
                'reason' => 'Bypassing the submission.',
            ])->assertStatus(422);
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
        $this->assertSame(['entered' => 0, 'moderation' => 2, 'approved' => 1, 'published' => 1], $sheet['counts']);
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
