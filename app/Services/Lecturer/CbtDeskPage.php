<?php

namespace App\Services\Lecturer;

use App\Models\AssessmentItem;
use App\Services\Admin\CbtBankRows;
use App\Services\Assessment\DeskPoints;

/**
 * The scheduling blueprint for one examination item: what the item is called, what it is worth, and the
 * banks its course holds. The lecturer chooses banks; which questions each bank contributes is the
 * drawing service's decision, so the blueprint reports the source rather than a question list.
 */
final class CbtDeskPage
{
    public function __construct(private readonly CbtBankRows $rows) {}

    /** @return array<string, mixed> */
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
     * The banks a sitting may draw from, with what each one holds.
     *
     * @return list<array{id: string, title: string, items: int, types: string}>
     */
    public function banks(string $courseId): array
    {
        return array_map(
            fn (array $row): array => [
                'id' => $row['id'],
                'title' => $row['topic'],
                'items' => $row['questions'],
                'types' => $row['types'],
            ],
            $this->rows->rows([$courseId], 'lecturer.cbt.banks.show'),
        );
    }
}
