<?php

namespace Tests\Feature\Learning;

use App\Enums\Learning\ClassStatus;
use App\Models\Enrolment;
use App\Models\Offering;
use App\Models\TeachingAllocation;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\Support\ClassroomTestCase;

final class ClassQuestionsTest extends ClassroomTestCase
{
    public function test_an_enrolled_learner_reads_and_asks_without_spoofing_identity_or_attendance(): void
    {
        $session = $this->classSession();
        $url = $this->questionsUrl($session);
        $learner = $this->person('ada');
        $this->actingAs($learner)->getJson($url)->assertOk()->assertExactJson([
            'questions' => [], 'canAsk' => true, 'canAnswer' => false,
        ]);

        $response = $this->postJson($url, [
            'body' => 'How do loops work?', 'user_id' => $this->person('lecturer')->id,
            'answer' => 'Forged answer', 'answered_by' => $learner->id,
        ])->assertCreated();

        $this->assertDatabaseHas('class_questions', [
            'class_id' => $session->id, 'user_id' => $learner->id,
            'body' => 'How do loops work?', 'answer' => null, 'answered_by' => null,
        ]);
        $this->assertDatabaseCount('attendance', 0);
        $this->assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'));
        $read = $this->getJson($url)->assertOk()->assertJsonCount(1, 'questions')
            ->assertJsonPath('questions.0.body', 'How do loops work?')
            ->assertJsonPath('questions.0.author', $learner->full_name)
            ->assertJsonPath('questions.0.answerUrl', null)
            ->assertJsonMissingPaths(['questions.0.email', 'questions.0.user_id']);
        $this->assertStringContainsString('no-store', (string) $read->headers->get('Cache-Control'));
    }

    #[TestWith(['lecturer'])]
    #[TestWith(['admin'])]
    public function test_assigned_staff_and_authorized_admin_can_ask_and_answer(string $role): void
    {
        $session = $this->classSession();
        $question = $this->askQuestion($session);
        $staff = $this->questionStaff($role);
        $url = $this->questionsUrl($session);
        $this->actingAs($staff)->getJson($url)->assertOk()
            ->assertJsonPath('canAsk', true)->assertJsonPath('canAnswer', true);
        $this->postJson($url, ['body' => 'Any follow-up questions?'])->assertCreated();
        $this->assertDatabaseHas('class_questions', ['class_id' => $session->id, 'user_id' => $staff->id, 'body' => 'Any follow-up questions?']);

        $response = $this->patchJson($url.'/'.$question, ['answer' => str_repeat('a', 2000)])->assertOk();

        $this->assertDatabaseHas('class_questions', ['id' => $question, 'answer' => str_repeat('a', 2000), 'answered_by' => $staff->id]);
        $this->assertNotNull(DB::table('class_questions')->where('id', $question)->value('answered_at'));
        $this->assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'));
        $this->getJson($url)->assertOk()->assertJsonPath('questions.0.answer', str_repeat('a', 2000))
            ->assertJsonPath('questions.0.answeredBy', $staff->full_name);
    }

    public function test_a_learner_cannot_answer_a_question_and_leaves_it_unchanged(): void
    {
        $session = $this->classSession();
        $question = $this->askQuestion($session);
        $before = $this->questionRows();

        $this->patchJson($this->questionsUrl($session).'/'.$question, ['answer' => 'Self-approved'])->assertForbidden();

        $this->assertSame($before, $this->questionRows());
    }

    #[TestWith(['outsider'])]
    #[TestWith(['withdrawn'])]
    #[TestWith(['unassigned'])]
    #[TestWith(['guardian'])]
    public function test_unrelated_or_withdrawn_accounts_get_404_without_reading_or_writing_questions(string $actor): void
    {
        $session = $this->classSession();
        $question = $this->askQuestion($session);
        $user = $this->deniedActor($actor);
        $url = $this->questionsUrl($session);
        $before = $this->questionRows();

        $this->actingAs($user)->getJson($url)->assertNotFound();
        $this->postJson($url, ['body' => 'Unauthorized question'])->assertNotFound();
        $this->patchJson($url.'/'.$question, ['answer' => 'Unauthorized answer'])->assertNotFound();

        $this->assertSame($before, $this->questionRows());
    }

    public function test_class_and_question_binding_mismatches_return_404_without_mutation(): void
    {
        $session = $this->classSession();
        $question = $this->askQuestion($session);
        $otherSession = $this->classSession();
        $otherOffering = Offering::whereExternalOfferingId('DEMO-CSC102-2026-1')->sole();
        $before = $this->questionRows();
        $this->actingAs($this->person('lecturer'));
        $wrongOffering = $this->questionsUrl($session, $otherOffering);

        $this->getJson($wrongOffering)->assertNotFound();
        $this->postJson($wrongOffering, ['body' => 'Wrong offering'])->assertNotFound();
        $this->patchJson($wrongOffering.'/'.$question, ['answer' => 'Wrong offering'])->assertNotFound();
        $this->patchJson($this->questionsUrl($otherSession).'/'.$question, ['answer' => 'Wrong class'])->assertNotFound();

        $this->assertSame($before, $this->questionRows());
    }

    public function test_cancelled_sessions_remain_readable_but_reject_questions_and_answers(): void
    {
        $session = $this->classSession();
        $question = $this->askQuestion($session);
        $session->forceFill(['status' => ClassStatus::Cancelled])->save();
        $url = $this->questionsUrl($session);
        $before = $this->questionRows();

        $this->getJson($url)->assertOk()->assertJsonPath('canAsk', false)->assertJsonCount(1, 'questions');
        $this->postJson($url, ['body' => 'Too late'])->assertForbidden();
        $this->actingAs($this->person('lecturer'))->patchJson($url.'/'.$question, ['answer' => 'Too late'])->assertForbidden();

        $this->assertSame($before, $this->questionRows());
    }

    #[TestWith([''])]
    #[TestWith(['oversized'])]
    public function test_empty_or_overlong_question_and_answer_bodies_return_422(string $input): void
    {
        $session = $this->classSession();
        $question = $this->askQuestion($session);
        $url = $this->questionsUrl($session);
        $body = $input === '' ? '' : str_repeat('x', 2001);

        $this->postJson($url, ['body' => $body])->assertUnprocessable()->assertJsonValidationErrors('body');
        $this->actingAs($this->person('lecturer'))->patchJson($url.'/'.$question, ['answer' => $body])
            ->assertUnprocessable()->assertJsonValidationErrors('answer');

        $this->assertDatabaseCount('class_questions', 1);
        $this->assertDatabaseHas('class_questions', ['id' => $question, 'answer' => null]);
    }

    public function test_a_question_at_the_2000_character_limit_is_persisted(): void
    {
        $session = $this->classSession();
        $body = str_repeat('q', 2000);

        $this->actingAs($this->person('ada'))->postJson($this->questionsUrl($session), ['body' => $body])
            ->assertCreated();

        $this->assertDatabaseHas('class_questions', ['class_id' => $session->id, 'body' => $body]);
    }

    public function test_unauthenticated_question_requests_return_401(): void
    {
        $session = $this->classSession();
        $question = $this->askQuestion($session);
        $url = $this->questionsUrl($session);

        $this->actingAsGuest()->getJson($url)->assertUnauthorized();
        $this->postJson($url, ['body' => 'Anonymous'])->assertUnauthorized();
        $this->patchJson($url.'/'.$question, ['answer' => 'Anonymous'])->assertUnauthorized();

        $this->assertDatabaseCount('class_questions', 1);
        $this->assertDatabaseHas('class_questions', ['id' => $question, 'answer' => null]);
    }

    private function deniedActor(string $actor): User
    {
        $learner = $this->person('ada');
        Enrolment::where('student_id', $learner->student->id)->where('offering_id', $this->offering->id)
            ->update(['status' => 'withdrawn']);
        TeachingAllocation::where('offering_id', $this->offering->id)->delete();

        return match ($actor) {
            'withdrawn' => $learner,
            'unassigned' => $this->person('lecturer'),
            'guardian' => $this->academicUser('guardian')->fresh(),
            default => User::factory()->create()->fresh(),
        };
    }
}
