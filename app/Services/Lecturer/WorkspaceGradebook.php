<?php

namespace App\Services\Lecturer;

use App\Enums\Assessment\ResultState;
use App\Models\Gradebook;
use App\Models\Offering;
use App\Services\Admin\GradebookRows;

/**
 * The lecturer's score sheet for one offering. Moderation and sheet links stay with the
 * assessment officers, so the rows carry marks and standing only.
 */
final class WorkspaceGradebook
{
    public function __construct(private readonly GradebookRows $rows) {}

    /** @return array<string, mixed>|null */
    public function build(Offering $offering): ?array
    {
        $book = Gradebook::query()->where('offering_id', $offering->id)->orderBy('id')->first();
        if ($book === null) {
            return null;
        }

        $sheet = $this->rows->for($book);

        return [
            'columns' => $sheet['columns'],
            'rows' => array_map(fn (array $row): array => [
                'id' => $row['id'],
                'student' => $row['student'],
                'matric' => $row['matric'],
                'marks' => $row['marks'],
                'total' => $row['total'],
                'grade' => $row['grade'],
                'state' => $row['state'],
                'stateLabel' => $row['state'] === null ? null : $this->label(ResultState::from($row['state'])),
            ], $sheet['rows']),
        ];
    }

    private function label(ResultState $state): string
    {
        return match ($state) {
            ResultState::Computed => 'Computed',
            ResultState::CorrectionRequested => 'Correction requested',
            ResultState::Approved => 'Approved',
            ResultState::Published => 'Published',
        };
    }
}
