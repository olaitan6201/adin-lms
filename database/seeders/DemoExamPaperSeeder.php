<?php

namespace Database\Seeders;

use App\Models\Examination;
use App\Services\Assessment\ChosenPaper;
use Brick\Math\BigDecimal;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use LogicException;

/**
 * The objective bank the prototype mid-term was written from and the paper that sitting keeps.
 *
 * A sitting has to reproduce the paper its questions were chosen for, so these rows are what closes a
 * question bank to every authoring door. Seeding them means the desk shows the freeze as soon as the demo
 * campus exists, instead of only after somebody schedules a sitting by hand. The bank and the slots are both
 * read back before they are written, so replaying the demo completes a half-built campus rather than doubling it.
 */
final class DemoExamPaperSeeder extends Seeder
{
    private const BANK = 'Mid-term objective bank';

    private const SITTING = 'ACC301 mid-term';

    /** How many questions the demo paper carries. */
    private const PAPER = 20;

    /** @var list<array{kind: string, count: int}> Each authored kind and how many questions the bank keeps of it. */
    private const KINDS = [
        ['kind' => 'mcq', 'count' => 70],
        ['kind' => 'true_false', 'count' => 28],
        ['kind' => 'gap_fill', 'count' => 12],
        ['kind' => 'matching', 'count' => 8],
        ['kind' => 'short_answer', 'count' => 42],
        ['kind' => 'essay', 'count' => 24],
    ];

    public function run(): void
    {
        if (! app()->environment('local')) {
            throw new LogicException('The prototype examination paper is for the local demo database only.');
        }

        $item = DB::table('assessment_items')->where('title', self::SITTING)->first();
        $exam = $item === null ? null : DB::table('examinations')->where('item_id', $item->id)->value('id');
        if ($exam === null) {
            return;
        }

        DB::transaction(function () use ($item, $exam): void {
            $course = $this->course($item->gradebook_id);
            $this->slots($exam, $this->bank($course), $course, (string) $item->maximum_score);
        });
    }

    /**
     * The course the sitting belongs to, and the bank of authored questions it draws on. An existing bank
     * is kept as it stands: its questions are already the paper's, and rewriting them would be the very
     * change the freeze exists to prevent.
     */
    private function bank(string $course): string
    {
        $existing = DB::table('question_banks')->where('course_id', $course)->where('topic', self::BANK)->value('id');

        if ($existing !== null) {
            return $existing;
        }

        $bank = $this->insert('question_banks', ['course_id' => $course, 'topic' => self::BANK]);
        $this->file($bank);

        return $bank;
    }

    private function course(string $gradebook): string
    {
        return (string) DB::table('gradebooks as g')
            ->join('offerings as o', 'o.id', '=', 'g.offering_id')
            ->join('curriculum_courses as c', 'c.id', '=', 'o.curriculum_course_id')
            ->where('g.id', $gradebook)
            ->value('c.course_id');
    }

    /** One question per authored kind, numbered so the prompts stay distinct across the bank. */
    private function file(string $bank): void
    {
        $number = 0;

        foreach (self::KINDS as $kind) {
            foreach (range(1, $kind['count']) as $ignored) {
                $question = $this->insert('questions', ['bank_id' => $bank]);
                $this->insert('question_versions', [
                    'question_id' => $question, 'revision' => 1, 'kind' => $kind['kind'],
                    'prompt' => 'Question '.++$number.' checks the concept taught this week.',
                ]);
            }
        }
    }

    /**
     * The blueprint a scheduled sitting keeps: the questions the paper carries and the mark each one pays
     * out of the item maximum. Composed through the paper service rather than hand-written rows, so the demo
     * paper holds the shape the desk actually produces.
     */
    private function slots(string $exam, string $bank, string $course, string $maximum): void
    {
        if (DB::table('exam_slots')->where('exam_id', $exam)->exists()) {
            return;
        }

        $chosen = DB::table('questions')->where('bank_id', $bank)->orderBy('id')->limit(self::PAPER)->pluck('id')->all();
        $hundredths = (int) round((float) $maximum * 100);
        $chosen = array_slice($chosen, 0, max(1, min(count($chosen), $hundredths)));
        if ($chosen === []) {
            return;
        }

        $rows = array_map(
            fn (string $question): array => ['question' => $question, 'points' => self::share($hundredths, count($chosen))],
            $chosen,
        );

        app(ChosenPaper::class)->compose(
            Examination::findOrFail($exam),
            $course,
            [$bank],
            $rows,
            BigDecimal::of($maximum),
        );
    }

    /** Each question's mark, in whole hundredths, so the paper never pays out more than the item reaches. */
    private static function share(int $hundredths, int $count): string
    {
        return sprintf('%.2F', intdiv($hundredths, $count) / 100);
    }

    /** @param array<string, mixed> $attributes */
    private function insert(string $table, array $attributes): string
    {
        $id = (string) Str::uuid7();
        DB::table($table)->insert(['id' => $id] + $attributes + ['created_at' => now(), 'updated_at' => now()]);

        return $id;
    }
}
