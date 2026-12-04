<?php

namespace App\Services\Lecturer;

/**
 * The prototype's four score-sheet states: the badge label and tone a result shows, and the counts
 * the workflow panel reads. Entered is the absence of a computed result.
 */
final class LecturerSheetStage
{
    /** @return array{key: string, label: string, tone: string} */
    public function stage(?string $state): array
    {
        return match ($state) {
            'published' => ['key' => 'published', 'label' => 'Published', 'tone' => 'emerald'],
            'approved' => ['key' => 'approved', 'label' => 'Approved', 'tone' => 'sky'],
            'computed', 'correction_requested' => ['key' => 'moderation', 'label' => 'In moderation', 'tone' => 'amber'],
            default => ['key' => 'entered', 'label' => 'Entered', 'tone' => 'slate'],
        };
    }

    /** @param array<string, int> $counts @return array<string, int> */
    public function counts(array $counts, int $awaiting = 0): array
    {
        return [
            'awaiting' => $awaiting,
            'entered' => max(($counts['uncomputed'] ?? 0) - $awaiting, 0),
            'moderation' => ($counts['computed'] ?? 0) + ($counts['correction_requested'] ?? 0),
            'approved' => $counts['approved'] ?? 0,
            'published' => $counts['published'] ?? 0,
        ];
    }
}
