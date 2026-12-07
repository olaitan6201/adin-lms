<?php

namespace App\Services\Student;

use App\Models\Enrolment;
use App\Models\Offering;
use App\Services\Learning\CourseAssessments;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Number;
use Illuminate\Support\Str;

/**
 * The two lists drawn beneath the lesson being read: the materials the desk attached to it, and the work
 * the course says that lesson sets.
 */
final class StudentCoursePlayerReading
{
    public function __construct(private readonly CourseAssessments $assessments) {}

    /**
     * The materials the desk attached to the lesson, and only what the desk let this learner see. The
     * download href is the desk's own, so the learner download rule stays in MaterialResource.
     *
     * @return list<array<string, mixed>>
     */
    public function resources(?array $lesson): array
    {
        $materials = collect($lesson['materials'] ?? []);
        $files = $materials->isEmpty() ? collect() : DB::table('material_versions as v')
            ->leftJoin('files as f', 'f.id', '=', 'v.file_id')
            ->whereIn('v.material_id', $materials->pluck('id')->all())
            ->get(['v.material_id', 'v.revision', 'f.filename', 'f.size_bytes'])
            ->keyBy(fn (object $row): string => $row->material_id.':'.$row->revision);

        return $materials->map(function (array $material) use ($files): array {
            $version = collect($material['versions'])->first();
            $file = $version === null ? null : $files->get($material['id'].':'.$version['revision']);

            return [
                'id' => (string) $material['id'], 'name' => (string) $material['title'],
                'typeLabel' => $this->typeLabel($file, $version),
                'sizeLabel' => $file?->size_bytes === null ? null : Number::fileSize((int) $file->size_bytes),
                'downloadHref' => $version['download'] ?? null,
            ];
        })->values()->all();
    }

    /** The work this lesson sets, in the words the course's own assessment list already uses. */
    public function activities(?array $lesson, Offering $offering, ?Enrolment $enrolment): array
    {
        if ($lesson === null) {
            return [];
        }
        $linked = DB::table('module_quizzes')->where('module_id', $lesson['id'])->pluck('assessment_item_id')
            ->merge(DB::table('assessment_items')->where('module_id', $lesson['id'])->pluck('id'))
            ->flip();

        return $this->assessments->rows($offering, false, $enrolment)
            ->filter(fn (array $row): bool => $linked->has($row['id']))
            ->map(fn (array $row): array => [
                'id' => (string) $row['id'], 'title' => (string) $row['title'],
                'kindLabel' => (string) $row['type'], 'detailLabel' => (string) $row['detail'],
                'href' => (string) $row['href'],
            ])->values()->all();
    }

    /** The format word the resource desk already uses for this version, so both desks name it alike. */
    private function typeLabel(?object $file, ?array $version): string
    {
        $filename = (string) $file?->filename;
        $extension = pathinfo($filename, PATHINFO_EXTENSION);

        return match (true) {
            $extension !== '' => Str::upper($extension),
            $filename !== '' => 'File',
            ($version['external_url'] ?? null) !== null => 'Link',
            default => 'Text',
        };
    }
}
