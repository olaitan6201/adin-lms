<?php

namespace App\Services\Lecturer;

use Illuminate\Support\Str;

final class LecturerOverviewTiles
{
    /**
     * @param  ?array{values: list<int>, label: string}  $spark
     * @return list<array<string, mixed>>
     */
    public function build(
        int $allocationCount,
        int $studentsTotal,
        int $awaiting,
        int $markingNew,
        int $liveThisWeek,
        int $recordings,
        ?int $mean,
        ?string $singleCode,
        ?array $spark,
    ): array {
        return [
            [
                'id' => 'courses',
                'label' => 'Allocated courses',
                'value' => (string) $allocationCount,
                'figure' => (string) $studentsTotal,
                'figureLabel' => $studentsTotal.' '.Str::plural('student', $studentsTotal).' total',
                'change' => null,
                'changeTone' => null,
                'changeLabel' => null,
                'icon' => 'book',
                'spark' => null,
            ],
            [
                'id' => 'marking',
                'label' => 'Awaiting marking',
                'value' => (string) $awaiting,
                'figure' => null,
                'figureLabel' => null,
                'change' => $markingNew.' arrived in the last 24 hours',
                'changeTone' => null,
                'changeLabel' => null,
                'icon' => 'clipboard',
                'spark' => null,
            ],
            [
                'id' => 'classes',
                'label' => 'Live classes this week',
                'value' => (string) $liveThisWeek,
                'figure' => (string) $recordings,
                'figureLabel' => $recordings.' '.Str::plural('recording', $recordings).' to publish',
                'change' => null,
                'changeTone' => null,
                'changeLabel' => null,
                'icon' => 'video',
                'spark' => null,
            ],
            [
                'id' => 'score',
                'label' => $singleCode === null ? 'Mean score' : "Mean score, {$singleCode}",
                'value' => $mean === null ? null : (string) $mean,
                'figure' => null,
                'figureLabel' => null,
                'change' => null,
                'changeTone' => null,
                'changeLabel' => null,
                'icon' => 'chart',
                'spark' => $spark,
            ],
        ];
    }
}
