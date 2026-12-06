<?php

namespace Database\Seeders;

use App\Enums\QuestionBankAccess;
use App\Models\Offering;
use App\Models\Question;
use App\Models\QuestionBank;
use App\Services\Assessment\QuestionAuthoring;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use LogicException;

/**
 * Demo question banks carrying the prototype's two access states: an objective bank is officers-only
 * and a comprehension bank is open to its lecturer. The prototype's own course codes are not part of
 * the demo campus, so each bank is attached to the demo offering that plays the same role.
 *
 * The open bank is filled and left with an unscheduled examination item, so both desks can be walked from
 * a banked question through to a scheduled sitting without typing a reference the demo does not already own.
 */
final class DemoQuestionBankSeeder extends Seeder
{
    private const ITEM = 'Programming Fundamentals end-term';

    private const MAXIMUM = '20';

    /** @var list<array{0: string, 1: string, 2: QuestionBankAccess, 3: list<array<string, mixed>>}> */
    private const BANKS = [
        ['DEMO-CSC101-2026-1', 'Objective bank', QuestionBankAccess::Restricted, []],
        ['DEMO-CSC102-2026-1', 'Comprehension prompts', QuestionBankAccess::Open, self::PROMPTS],
    ];

    /** One question per authored kind, written the way the desk's own form files them. */
    private const PROMPTS = [
        [
            'kind' => 'mcq',
            'prompt' => 'Which construct repeats a block while its condition still holds?',
            'options' => ['while', 'if', 'switch', 'return'],
            'accepted' => 'while',
        ],
        [
            'kind' => 'true_false',
            'prompt' => 'A function has to hand a value back to whoever called it.',
            'accepted' => 'False',
        ],
        [
            'kind' => 'gap_fill',
            'prompt' => 'The {{a}} keyword leaves a loop early, and {{b}} skips only the current round.',
            'gaps' => [['break'], ['continue']],
        ],
        [
            'kind' => 'matching',
            'prompt' => 'Match each symptom to the fault that explains it.',
            'matching' => [
                ['left' => 'A list shrinks while you walk it', 'right' => 'Removing rows inside the loop'],
                ['left' => 'The same value every run', 'right' => 'Seed never changes'],
            ],
        ],
        [
            'kind' => 'short_answer',
            'prompt' => 'State in one line what a stack overflow reports.',
            'guide' => 'One mark for naming the call stack, one for depth beyond the limit.',
            'keywords' => ['call stack', 'depth'],
        ],
        [
            'kind' => 'essay',
            'prompt' => 'Explain how you would find the cause of a test that fails only on Fridays.',
            'guide' => 'Award marks for a reproducible case, an isolated dependency and a fix that is tested.',
            'keywords' => ['flaky', 'isolate', 'regression'],
        ],
    ];

    public function run(): void
    {
        if (! app()->environment('local', 'testing')) {
            throw new LogicException('The demo question banks are for local and test databases only.');
        }

        DB::transaction(function (): void {
            foreach (self::BANKS as [$reference, $topic, $access, $prompts]) {
                $this->bank($reference, $topic, $access, $prompts);
            }
        });
    }

    /**
     * @param  list<array<string, mixed>>  $prompts
     */
    private function bank(string $reference, string $topic, QuestionBankAccess $access, array $prompts): void
    {
        $offering = Offering::where('external_offering_id', $reference)->sole();
        $course = $offering->curriculumCourse->course_id;
        $bank = QuestionBank::where('course_id', $course)->where('topic', $topic)->first()
            ?? QuestionBank::forceCreate(['course_id' => $course, 'topic' => $topic, 'access' => $access]);

        if ($prompts === []) {
            return;
        }

        $this->item($offering);

        if (Question::where('bank_id', $bank->id)->exists()) {
            return;
        }

        foreach ($prompts as $prompt) {
            app(QuestionAuthoring::class)->create($course, ['bank' => $bank->id] + $prompt);
        }
    }

    /**
     * An examination item with no sitting yet is what the desk's Schedule examination lists. The weight stays
     * zero because the demo offers a paper to build, not a grade to compute. An offering whose gradebook was
     * never activated has nothing to weigh a paper against, so its item is left out instead of invented.
     */
    private function item(Offering $offering): void
    {
        $book = DB::table('gradebooks')->where('offering_id', $offering->id)->value('id');

        if ($book === null || DB::table('assessment_items')->where('title', self::ITEM)->exists()) {
            return;
        }

        DB::table('assessment_items')->insert([
            'id' => (string) Str::uuid7(),
            'gradebook_id' => $book,
            'title' => self::ITEM,
            'kind' => 'exam',
            'weight_percent' => 0,
            'maximum_score' => self::MAXIMUM,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }
}
