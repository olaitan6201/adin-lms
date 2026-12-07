<?php

namespace App\Services\Admin;

use App\Models\AssessmentItem;
use App\Services\Assessment\DeskPoints;

/**
 * Admin CBT desk payload: bank and sitting tables, the integrity log and the scheduling blueprint.
 */
final class CbtDeskPage
{
    public function __construct(
        private CbtBankRows $rows,
        private CbtExamRows $exams,
        private CbtIntegrityLog $log,
    ) {}

    /** @return array<string, mixed> */
    public function read(): array
    {
        $banks = $this->rows->rows();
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
                'offerings' => route('admin.cbt.offerings', absolute: false),
                'items' => route('admin.cbt.items', absolute: false),
                'banks' => route('admin.cbt.banks', absolute: false),
                'paper' => route('admin.cbt.paper', absolute: false),
                'blueprint' => route('admin.cbt.blueprint', absolute: false),
                'questions' => route('admin.cbt.questions.store', absolute: false),
                'figures' => route('admin.cbt.figures', absolute: false),
                'examinations' => route('admin.cbt.examinations.store', absolute: false),
                'copyBank' => route('admin.cbt.banks.copy', absolute: false),
            ],
        ];
    }

    /**
     * The scheduling blueprint for one examination item: what it is called, what it can reach and the banks
     * its course holds. The officer names the questions and their marks, so this reports the palette a paper
     * is picked out of rather than the paper itself — the same read the lecturer desk is given.
     *
     * @return array<string, mixed>
     */
    public function blueprint(AssessmentItem $item): array
    {
        return [
            'item' => $item->id,
            'title' => $item->title,
            'maximum' => DeskPoints::show((string) $item->maximum_score),
            'banks' => $this->banks((string) $item->courseId()),
        ];
    }

    /**
     * The banks this item's course holds, which the officer names a paper out of.
     *
     * @return list<array{id: string, title: string, items: int, types: string}>
     */
    public function banks(string $courseId): array
    {
        return $this->rows->picks([$courseId], 'admin.cbt.banks.show');
    }
}
