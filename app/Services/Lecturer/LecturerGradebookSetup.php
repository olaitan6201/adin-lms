<?php

namespace App\Services\Lecturer;

use App\Services\Assessment\ComponentPresets;
use App\Services\Assessment\GradeBoundaryScale;

/**
 * The starting point of a lecturer's gradebook configuration: the five components the prototype
 * offers, each with the institution's default percentage, and the A–F scale the examination
 * officer owns. The lecturer enables components and sets percentages; the scale is read-only here.
 */
final class LecturerGradebookSetup
{
    public function __construct(
        private readonly GradeBandDisplay $display,
        private readonly GradeBoundaryScale $scale,
    ) {}

    /** @return array<string, mixed> */
    public function build(): array
    {
        return [
            'components' => array_map(fn (array $component): array => [
                'key' => $component['key'],
                'title' => $component['title'],
                'weight' => $component['weight'],
            ], ComponentPresets::all()),
            'boundaries' => $this->display->rows($this->scale->current()),
        ];
    }
}
