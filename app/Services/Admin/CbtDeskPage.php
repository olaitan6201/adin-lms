<?php

namespace App\Services\Admin;

use App\Enums\Assessment\ItemKind;
use App\Models\AssessmentItem;
use App\Models\QuestionBank;
use App\Models\User;
use App\Services\Assessment\DeskPoints;
use App\Services\Assessment\QuestionBankBrowser;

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
            // Every route in this group already passed the institution-scoped examinations gate.
            'capabilities' => [
                'author' => true,
            ],
            'defaults' => CbtDeskDefaults::read(),
            'routes' => [
                'page' => route('admin.cbt', absolute: false),
                'courses' => route('admin.cbt.courses', absolute: false),
                'items' => route('admin.cbt.items', absolute: false),
                'blueprint' => route('admin.cbt.blueprint', absolute: false),
                'questions' => route('admin.cbt.questions.store', absolute: false),
                'figures' => route('admin.cbt.figures', absolute: false),
                'examinations' => route('admin.cbt.examinations.store', absolute: false),
            ],
        ];
    }

    /** @return array<string, mixed> */
    public function blueprint(User $reader, AssessmentItem $item): array
    {
        abort_unless($item->kind === ItemKind::Exam, 404);
        $course = $item->courseId();

        return [
            'item' => $item->id,
            'title' => $item->title,
            'maximum' => DeskPoints::show((string) $item->maximum_score),
            'questions' => $this->browser->latest($reader, $course)->all(),
            'topics' => QuestionBank::where('course_id', $course)
                ->orderBy('topic')
                ->get(['id', 'topic'])
                ->map(fn (QuestionBank $bank): array => ['id' => $bank->id, 'topic' => $bank->topic])
                ->all(),
        ];
    }
}
