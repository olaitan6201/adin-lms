<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use LogicException;

/**
 * The objective bank the prototype mid-term draws on and the blueprint that sitting keeps.
 *
 * A sitting has to reproduce the paper it drew, so these rows are what closes a question bank to every
 * authoring door. Seeding them means the desk shows the freeze as soon as the demo campus exists, instead
 * of only after somebody schedules a sitting by hand. The bank and the slots are both read back before
 * they are written, so replaying the demo completes a half-built campus rather than doubling it.
 */
final class DemoExamPaperSeeder extends Seeder
{
    private const BANK = 'Mid-term objective bank';

    private const SITTING = 'ACC301 mid-term';

    /** @var list<array{kind: string, count: int}> Each authored kind and how many questions the bank keeps of it. */
    private const KINDS = [
        ['kind' => 'mcq', 'count' => 70],
        ['kind' => 'true_false', 'count' => 28],
        ['kind' => 'gap_fill', 'count' => 12],
        ['kind' => 'matching', 'count' => 8],
        ['kind' => 'short_answer', 'count' => 42],
        ['kind' => 'essay', 'count' => 24],
    ];

    /** @var list<array{kind: string, count: int, points: string}> Pinned revisions, then the slots that draw at random. */
    private const SLOTS = [
        ['kind' => 'mcq', 'count' => 48, 'points' => '1'],
        ['kind' => 'essay', 'count' => 4, 'points' => '10'],
        ['kind' => 'draw', 'count' => 2, 'points' => '6'],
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
            $bank = $this->bank($item->gradebook_id);
            $this->slots($exam, $bank, $this->filed($bank));
        });
    }

    /**
     * The course the sitting belongs to, and the bank of authored questions it draws on. An existing bank
     * is kept as it stands: its questions are already the paper's, and rewriting them would be the very
     * change the freeze exists to prevent.
     */
    private function bank(string $gradebook): string
    {
        $course = $this->course($gradebook);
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
     * The first revision of every question in the bank, filed by kind.
     *
     * @return array<string, list<string>>
     */
    private function filed(string $bank): array
    {
        $rows = DB::table('question_versions as v')
            ->join('questions as q', 'q.id', '=', 'v.question_id')
            ->where('q.bank_id', $bank)
            ->where('v.revision', 1)
            ->orderBy('v.id')
            ->get(['v.id', 'v.kind']);

        $versions = [];
        foreach ($rows as $row) {
            $versions[$row->kind][] = $row->id;
        }

        return $versions;
    }

    /**
     * Fifty-four slots adding up to the item's hundred marks: fifty-two pinned questions and two that draw
     * from the bank at random. The pinned rows take the bank in order, so the paper is the same on a reseed.
     *
     * @param  array<string, list<string>>  $versions
     */
    private function slots(string $exam, string $bank, array $versions): void
    {
        if (DB::table('exam_slots')->where('exam_id', $exam)->exists()) {
            return;
        }

        $taken = [];
        $position = 0;

        foreach (self::SLOTS as $slot) {
            $draw = $slot['kind'] === 'draw';

            foreach (range(1, $slot['count']) as $ignored) {
                $this->insert('exam_slots', [
                    'exam_id' => $exam,
                    'position' => ++$position,
                    'points' => $slot['points'],
                    'fixed_version_id' => $draw ? null : $versions[$slot['kind']][$taken[$slot['kind']] ?? 0],
                    'draw_from_bank_id' => $draw ? $bank : null,
                ]);

                if (! $draw) {
                    $taken[$slot['kind']] = ($taken[$slot['kind']] ?? 0) + 1;
                }
            }
        }
    }

    /** @param array<string, mixed> $attributes */
    private function insert(string $table, array $attributes): string
    {
        $id = (string) Str::uuid7();
        DB::table($table)->insert(['id' => $id] + $attributes + ['created_at' => now(), 'updated_at' => now()]);

        return $id;
    }
}
