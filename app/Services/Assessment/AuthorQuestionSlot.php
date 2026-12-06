<?php

namespace App\Services\Assessment;

use App\Models\Examination;
use App\Models\ExamSlot;
use App\Models\Question;
use App\Models\QuestionBank;
use App\Models\QuestionVersion;

class AuthorQuestionSlot
{
    public function __construct(
        private QuestionDefinition $definition,
        private ScheduledBanks $scheduled,
    ) {}

    /**
     * File the question a blueprint row describes and pin it, or leave the slot free to draw, on `$bank`.
     *
     * The sitting being built is excluded from the freeze: a blueprint may name the same fresh bank on
     * several rows, and the first row would otherwise look like a schedule that already exists.
     */
    public function add(Examination $exam, string $course, int $position, array $row): void
    {
        $bank = QuestionBank::where('course_id', $course)->where('topic', $row['topic'])->lockForUpdate()->first();

        if ($bank === null) {
            $bank = QuestionBank::forceCreate(['course_id' => $course, 'topic' => $row['topic']]);
        } else {
            $this->scheduled->refuse($bank, 'topic', $exam->id);
        }

        $question = Question::forceCreate(['bank_id' => $bank->id]);
        $version = QuestionVersion::forceCreate($this->definition->fromInput($row) + [
            'question_id' => $question->id,
            'revision' => 1,
        ]);
        $random = $row['draw'] ?? false;
        ExamSlot::forceCreate([
            'exam_id' => $exam->id,
            'position' => $position + 1,
            'points' => $row['points'],
            'fixed_version_id' => $random ? null : $version->id,
            'draw_from_bank_id' => $random ? $bank->id : null,
        ]);
    }

    /**
     * Pin the revision a blueprint row chose. The owning bank is held first: attaching a sitting is allowed on
     * a frozen bank, but only against the state the author sees, so the lock keeps a concurrent revision and a
     * concurrent schedule from each deciding against the other's half-written row.
     */
    public function selectVersion(Examination $exam, string $course, int $position, array $row): void
    {
        $version = QuestionVersion::whereHas('question.bank', fn ($query) => $query->where('course_id', $course))
            ->with('question:id,bank_id')
            ->findOrFail($row['version_id']);
        QuestionBank::query()->lockForUpdate()->findOrFail((string) $version->question->bank_id);
        ExamSlot::forceCreate([
            'exam_id' => $exam->id,
            'position' => $position + 1,
            'points' => $row['points'],
            'fixed_version_id' => $version->id,
            'draw_from_bank_id' => null,
        ]);
    }
}
