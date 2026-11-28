<?php

namespace App\Services\Lookups;

use App\Models\Offering;

final class OfferingLabels
{
    public static function label(Offering $offering): string
    {
        $course = self::course($offering);

        if ($course !== null) {
            return $course;
        }

        $context = self::context($offering);

        return $context !== null ? "Offering · $context" : 'Offering without course record';
    }

    public static function description(Offering $offering): ?string
    {
        return self::course($offering) !== null ? self::context($offering) : null;
    }

    public static function context(Offering $offering): ?string
    {
        $semester = $offering->semester;

        return trim(implode(' · ', array_filter([
            $semester?->session?->label,
            $semester ? 'Semester '.$semester->position : null,
            $offering->section ? 'Section '.$offering->section : null,
        ])), ' ·') ?: null;
    }

    private static function course(Offering $offering): ?string
    {
        $course = $offering->curriculumCourse;
        $code = $course?->course?->code;
        $title = $course?->title;

        return match (true) {
            $code !== null && $title !== null => "{$code} · {$title}",
            $code !== null => $code,
            $title !== null => $title,
            default => null,
        };
    }
}
