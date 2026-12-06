<?php

namespace Tests\Feature\Assessment;

use App\Enums\Assessment\ItemKind;
use App\Enums\Assessment\RoundingRule;
use App\Models\AssessmentItem;
use App\Models\CurriculumCourse;
use App\Models\Examination;
use App\Models\Gradebook;
use App\Models\GradingPolicy;
use App\Models\Lecturer;
use App\Models\Offering;
use App\Models\Question;
use App\Models\QuestionBank;
use App\Models\QuestionVersion;
use App\Models\TeachingAllocation;
use App\Models\User;
use Database\Seeders\AuthoritySeeder;
use Tests\Support\GateBank;
use Tests\TestCase;

/**
 * The bank freeze is decided while the bank's row is locked, so a sitting committed while a write was still
 * thinking cannot land behind that write. Every writer that closes a bank is run here while a second
 * connection holds the bank row, and has to fail waiting for it. See `Tests\Support\GateBank` for the
 * database and the lock that make the wait observable; these skip on the suite's SQLite.
 */
class BankFreezeLockTest extends TestCase
{
    use GateBank;

    private User $lecturer;

    private Offering $offering;

    private Gradebook $book;

    protected function setUp(): void
    {
        parent::setUp();
        $this->openGateDatabase();
        $this->seed(AuthoritySeeder::class);
        $this->offering = Offering::factory()->create(['curriculum_course_id' => CurriculumCourse::factory()]);
        $this->lecturer = $this->allocateLecturer($this->offering);
        $this->book = Gradebook::forceCreate([
            'offering_id' => $this->offering->id,
            'policy_id' => GradingPolicy::forceCreate([
                'name' => 'Gate',
                'version' => 1,
                'rounding_rule' => RoundingRule::HalfUp,
            ])->id,
        ]);
    }

    public function test_adding_a_question_waits_for_the_bank_row_it_writes(): void
    {
        $bank = $this->bank('Adds');
        // The payload names the bank outright, so nothing but the freeze check stands between it and a write.
        $payload = $this->mcq('Adds', 'Added while the bank row is held', 'Two') + ['bank' => $bank->id];
        $this->holdBankRow($bank);

        $this->assertWaitsForTheBankRow(fn () => $this->as($this->lecturer)->post('/lecturer/cbt/questions', $payload));
        $this->assertSame(0, QuestionVersion::count());

        $this->releaseBankRow();
        $this->as($this->lecturer)->post('/lecturer/cbt/questions', $payload)->assertSessionHasNoErrors();
        $this->assertSame(1, QuestionVersion::count());
    }

    public function test_filing_a_revision_waits_for_the_bank_row_that_decides_it(): void
    {
        $bank = $this->bank('Revises');
        $version = $this->version($bank);
        $payload = $this->mcq('Revises', 'Revised while the bank row is held', 'One');
        $door = "/lecturer/cbt/questions/{$version->question_id}";
        $this->holdBankRow($bank);

        $this->assertWaitsForTheBankRow(fn () => $this->as($this->lecturer)->put($door, $payload));
        $this->assertSame(1, QuestionVersion::count());
        $this->assertSame('Original prompt', $version->fresh()->prompt);

        $this->releaseBankRow();
        $this->as($this->lecturer)->put($door, $payload)->assertSessionHasNoErrors();
        $this->assertSame(2, QuestionVersion::where('question_id', $version->question_id)->count());
    }

    /**
     * A sitting claims the bank, so it takes the same lock as the writes that claim closes. Once it lands,
     * the authoring door it shut behind it is the point of the whole exercise.
     */
    public function test_scheduling_a_sitting_waits_for_the_bank_row_it_claims(): void
    {
        $bank = $this->bank('Claims');
        $version = $this->version($bank);
        $item = $this->examItem();
        $door = '/lecturer/cbt/examinations';
        $this->holdBankRow($bank);

        $this->assertWaitsForTheBankRow(fn () => $this->as($this->lecturer)->post($door, $this->sitting($item, $version->id)));
        $this->assertSame(0, Examination::count());

        $this->releaseBankRow();
        $this->as($this->lecturer)->post($door, $this->sitting($item, $version->id))->assertSessionHasNoErrors();
        $this->as($this->lecturer)->post('/lecturer/cbt/questions', $this->mcq('Claims', 'Added after the claim', 'One') + [
            'bank' => $bank->id,
        ])->assertSessionHasErrors('topic');
    }

    private function allocateLecturer(Offering $offering): User
    {
        $lecturer = Lecturer::factory()->create();
        TeachingAllocation::factory()->create([
            'offering_id' => $offering->id,
            'lecturer_id' => $lecturer->id,
        ]);
        $this->artisan('authority:grant', [
            'user' => $lecturer->user->id,
            'role' => 'lecturer',
            'scope' => 'offering:'.$offering->id,
        ])->assertSuccessful();

        return $lecturer->user;
    }

    private function bank(string $topic): QuestionBank
    {
        return QuestionBank::forceCreate([
            'course_id' => $this->offering->curriculumCourse->course_id,
            'topic' => $topic,
        ]);
    }

    private function version(QuestionBank $bank): QuestionVersion
    {
        $question = Question::forceCreate(['bank_id' => $bank->id]);

        return QuestionVersion::forceCreate([
            'question_id' => $question->id,
            'revision' => 1,
            'kind' => 'mcq',
            'prompt' => 'Original prompt',
            'options' => ['One', 'Two'],
            'marking_key' => ['accepted' => ['Two']],
        ]);
    }

    private function examItem(): AssessmentItem
    {
        return AssessmentItem::forceCreate([
            'gradebook_id' => $this->book->id,
            'title' => 'Gate mid-term',
            'kind' => ItemKind::Exam,
            'weight_percent' => '100',
            'maximum_score' => '10',
        ]);
    }

    /** @return array<string, mixed> */
    private function mcq(string $topic, string $prompt, string $accepted): array
    {
        return [
            'topic' => $topic,
            'kind' => 'mcq',
            'prompt' => $prompt,
            'options' => ['One', 'Two'],
            'accepted' => $accepted,
        ];
    }

    /** @return array<string, mixed> */
    /** @return array<string, mixed> */
    private function sitting(AssessmentItem $item, string $version): array
    {
        return [
            'item' => $item->id,
            'title' => $item->title,
            'opens_at' => now()->subHour(),
            'closes_at' => now()->addHour(),
            'duration_seconds' => 600,
            'max_attempts' => 1,
            'selections' => [['version_id' => $version, 'points' => '10']],
        ];
    }

    private function as(User $user): static
    {
        return $this->actingAs($user)->withSession(['security.mfa_user' => $user->id]);
    }
}
