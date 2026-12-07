<?php

namespace App\Services\Lecturer;

use App\Models\AssessmentItem;
use App\Services\Admin\CbtBankRows;
use App\Services\Assessment\DeskPoints;

/**
 * The scheduling blueprint for one examination item: what the item is called, what it can reach and the
 * banks its course holds. The lecturer names the questions and their marks, so the blueprint reports the
 * palette a paper is picked out of rather than the paper itself.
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
     * The banks this item's course holds, which the lecturer names a paper out of.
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
