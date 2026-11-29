<?php

namespace App\Services\Admin;

use App\Enums\Assessment\ItemKind;
use App\Models\AssessmentItem;
use App\Models\QuestionBank;
use App\Services\Assessment\DeskPoints;
use App\Services\Assessment\QuestionBankBrowser;
use Carbon\CarbonImmutable;

/**
 * Admin CBT desk payload: bank and sitting tables, the integrity log and the scheduling blueprint.
 */
final class CbtDeskPage
{
    public function __construct(
        private CbtBankRows $banks,
        private CbtExamRows $exams,
        private CbtIntegrityLog $log,
        private QuestionBankBrowser $browser,
    ) {}

    /** @return array<string, mixed> */
    public function read(): array
    {
        $banks = $this->banks->rows();
        $exams = $this->exams->rows();

        return [
            'banks' => $banks,
            'exams' => $exams,
            'log' => $this->log->latest(),
            'counts' => [
                'banks' => count($banks),
                'exams' => count($exams),
                'accommodations' => array_sum(array_column($exams, 'accommodations')),
            ],
            'defaults' => [
                'durationSeconds' => 3600,
                'maxAttempts' => 1,
                'opensAt' => CarbonImmutable::now()->utc()->addDay()->format('Y-m-d\TH:i'),
                'closesAt' => CarbonImmutable::now()->utc()->addDay()->addHours(2)->format('Y-m-d\TH:i'),
            ],
            'routes' => [
                'page' => route('admin.cbt', absolute: false),
                'courses' => route('admin.cbt.courses', absolute: false),
                'items' => route('admin.cbt.items', absolute: false),
                'blueprint' => route('admin.cbt.blueprint', absolute: false),
                'questions' => route('admin.cbt.questions.store', absolute: false),
                'examinations' => route('admin.cbt.examinations.store', absolute: false),
            ],
        ];
    }

    /** @return array<string, mixed> */
    public function blueprint(AssessmentItem $item): array
    {
        abort_unless($item->kind === ItemKind::Exam, 404);
        $course = $item->courseId();

        return [
            'item' => $item->id,
            'title' => $item->title,
            'maximum' => DeskPoints::show((string) $item->maximum_score),
            'questions' => $this->browser->latest($course)->all(),
            'topics' => QuestionBank::where('course_id', $course)
                ->orderBy('topic')
                ->get(['id', 'topic'])
                ->map(fn (QuestionBank $bank): array => ['id' => $bank->id, 'topic' => $bank->topic])
                ->all(),
        ];
    }
}
