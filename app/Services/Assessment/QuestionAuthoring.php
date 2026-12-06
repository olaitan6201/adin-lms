<?php

namespace App\Services\Assessment;

use App\Models\Question;
use App\Models\QuestionBank;
use App\Models\QuestionVersion;
use Illuminate\Support\Facades\DB;

class QuestionAuthoring
{
    public function __construct(
        private QuestionDefinition $definition,
        private ScheduledBanks $scheduled,
    ) {}

    /**
     * File a new question. The payload names either one bank it already exists in, or the topic of the
     * bank to create on `$course`; a named bank always wins, because its topic was settled when it was made.
     */
    public function create(?string $course, array $data): QuestionVersion
    {
        return DB::transaction(function () use ($course, $data): QuestionVersion {
            $bank = $this->bank($course, $data);
            $this->scheduled->refuse($bank, 'topic');
            $question = Question::forceCreate(['bank_id' => $bank->id]);

            return $this->version($question, $data, 1);
        });
    }

    public function update(Question $question, string $course, array $data): QuestionVersion
    {
        return DB::transaction(function () use ($question, $course, $data): QuestionVersion {
            $owned = Question::with('bank')->whereHas('bank', fn ($query) => $query->where('course_id', $course))
                ->lockForUpdate()
                ->findOrFail($question->id);
            $this->scheduled->refuse($owned->bank, 'topic');
            $revision = 1 + (int) QuestionVersion::where('question_id', $owned->id)->max('revision');

            return $this->version($owned, $data, $revision);
        });
    }

    private function bank(?string $course, array $data): QuestionBank
    {
        $bankId = $data['bank'] ?? null;

        if ($bankId !== null && $bankId !== '') {
            return QuestionBank::query()->lockForUpdate()->findOrFail((string) $bankId);
        }

        $topic = trim((string) $data['topic']);

        return QuestionBank::where('course_id', $course)->where('topic', $topic)->lockForUpdate()->first()
            ?? QuestionBank::forceCreate([
                'course_id' => $course,
                'topic' => $topic,
            ]);
    }

    private function version(Question $question, array $data, int $revision): QuestionVersion
    {
        return QuestionVersion::forceCreate($this->definition->fromInput($data) + [
            'question_id' => $question->id,
            'revision' => $revision,
        ]);
    }
}
