<?php

namespace App\Http\Resources\Academics;

use App\Models\AcademicLevel;
use App\Models\CourseOutcome;
use App\Models\CurriculumCourse;
use App\Models\OutcomeMapping;
use App\Models\Prerequisite;
use App\Models\ProgrammeOutcome;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

final class CurriculumCataloguePageResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $page = $this->resource;
        $version = $page['version'];
        $id = $version?->id;
        $editor = $request->user()?->can('edit-academic-core') === true;
        $mapper = $request->user()?->can('map-outcomes') === true;

        return [
            'entries' => $page['entries']
                ->map(fn (CurriculumCourse $entry): array => $this->entry($entry, $editor, $id))->all(),
            'courseOutcomes' => $page['courseOutcomes']
                ->map(fn (CourseOutcome $o): array => $this->courseOutcome($o, $editor, $id))->all(),
            'programmeOutcomes' => $page['programmeOutcomes']
                ->map(fn (ProgrammeOutcome $o): array => $this->programmeOutcome($o, $editor, $id))->all(),
            'version' => $version === null
                ? null
                : CurriculumCatalogueSelectionResource::make($version)->resolve($request),
            'approverName' => $page['approverName'],
            'mappings' => $page['mappings']
                ->map(fn (OutcomeMapping $m): array => $this->mapping($m, $mapper, $id))->all(),
            'prerequisites' => $page['prerequisites']->map(fn (Prerequisite $prerequisite): array => [
                'id' => $prerequisite->id,
                'curriculum_course_id' => $prerequisite->curriculum_course_id,
                'required_course_id' => $prerequisite->required_course_id,
            ])->all(),
            'versions' => CurriculumCatalogueListingResource::make($page['versions'])->resolve($request),
            'levels' => $page['levels']->map(fn (AcademicLevel $level): array => [
                'id' => $level->id,
                'name' => $level->label,
            ])->all(),
        ];
    }

    /**
     * One guarded write the desk may attempt against a record of the selected version.
     *
     * The gate decides whether the door is published; whether the version still admits the write is the service's
     * answer, so a door published for a version that has left Draft is refused with the message the desk shows.
     */
    private function door(bool $admitted, ?string $version, string $route, string $key, ?string $record): ?string
    {
        if (! $admitted || $version === null) {
            return null;
        }

        $path = ['version' => $version];

        if ($record !== null) {
            $path[$key] = $record;
        }

        return route("academics.curriculum.$route", $path, false);
    }

    /**
     * Keep the legacy database-native wire values for credits and compulsory.
     *
     * @return array<string, mixed>
     */
    private function entry(CurriculumCourse $entry, bool $editor, ?string $version): array
    {
        return [
            'doors' => [
                'update' => $this->door($editor, $version, 'entries.update', 'entry', $entry->id),
                'courseOutcomes' => $this->door($editor, $version, 'outcomes.course.store', 'entry', $entry->id),
            ],
            'id' => $entry->id,
            'curriculum_id' => $entry->curriculum_id,
            'course_id' => $entry->course_id,
            'title' => $entry->title,
            'description' => $entry->description,
            'outline' => $entry->outline,
            'credits' => $entry->getRawOriginal('credits'),
            'level_id' => $entry->level_id,
            'semester_position' => $entry->semester_position,
            'compulsory' => $entry->getRawOriginal('compulsory'),
            'course_revision_id' => $entry->course_revision_id,
            'academic_programme_id' => $entry->academic_programme_id,
            'programme_level_id' => $entry->programme_level_id,
            'category' => $entry->category,
            'requirement_mode' => $entry->requirement_mode,
            'code' => $entry->code,
        ];
    }

    /** @return array<string, mixed> */
    private function courseOutcome(CourseOutcome $outcome, bool $editor, ?string $version): array
    {
        return [
            'id' => $outcome->id,
            'curriculum_course_id' => $outcome->curriculum_course_id,
            'statement' => $outcome->statement,
            'doors' => [
                'update' => $this->door($editor, $version, 'outcomes.course.update', 'outcome', $outcome->id),
            ],
        ];
    }

    /** @return array<string, mixed> */
    private function programmeOutcome(ProgrammeOutcome $outcome, bool $editor, ?string $version): array
    {
        return [
            'id' => $outcome->id,
            'curriculum_id' => $outcome->curriculum_id,
            'statement' => $outcome->statement,
            'doors' => [
                'update' => $this->door($editor, $version, 'outcomes.programme.update', 'outcome', $outcome->id),
            ],
        ];
    }

    /** @return array<string, mixed> */
    private function mapping(OutcomeMapping $mapping, bool $mapper, ?string $version): array
    {
        return [
            'id' => $mapping->id,
            'course_outcome_id' => $mapping->course_outcome_id,
            'programme_outcome_id' => $mapping->programme_outcome_id,
            'doors' => [
                'destroy' => $this->door($mapper, $version, 'outcome-mappings.destroy', 'mapping', $mapping->id),
            ],
        ];
    }
}
