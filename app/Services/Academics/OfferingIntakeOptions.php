<?php

namespace App\Services\Academics;

use App\Enums\CurriculumStatus;
use App\Models\CurriculumCourse;
use App\Models\Semester;
use App\Services\Lookups\LikeSearch;
use Illuminate\Database\Eloquent\Builder;

/**
 * Server-backed references the delivery desk needs to register an offering: the approved
 * curriculum courses a section may be built from, and the semesters it may be timed to. The
 * structure-copy picker chooses between offerings the desk register already lists, so no
 * offering lookup is served from here.
 */
final class OfferingIntakeOptions
{
    private const MAX_TERMS = 5;

    /** @return list<array{value: string, label: string, description: string|null}> */
    public function courses(string $query): array
    {
        $terms = $this->searchTerms($query);

        return CurriculumCourse::query()
            ->whereNull('course_revision_id')
            ->whereHas('curriculum', function (Builder $curriculum): void {
                $curriculum->whereNull('academic_pathway_id');
                $curriculum->where('status', CurriculumStatus::Approved);
            })
            ->where(function (Builder $builder) use ($terms): void {
                // Every word has to appear somewhere in the code or the title, so 'acc 201' finds ACC201.
                foreach ($terms as $term) {
                    $builder->where(function (Builder $match) use ($term): void {
                        LikeSearch::contains($match, 'title', $term);
                        $match->orWhereHas(
                            'course',
                            fn (Builder $course) => LikeSearch::contains($course, 'code', $term),
                        );
                    });
                }
            })
            ->with(['course:id,code', 'curriculum.programme:id,name', 'curriculum:id,version,programme_id'])
            ->orderBy('title')
            ->limit(20)
            ->get()
            ->map(fn (CurriculumCourse $entry): array => [
                'value' => $entry->id,
                'label' => trim($entry->course?->code.' · '.$entry->title, ' ·'),
                'description' => $this->programme($entry),
            ])
            ->all();
    }

    /**
     * @return list<string>
     */
    private function searchTerms(string $query): array
    {
        return array_slice(preg_split('/\s+/u', trim($query), -1, PREG_SPLIT_NO_EMPTY) ?: [], 0, self::MAX_TERMS);
    }

    /** @return list<array{value: string, label: string}> */
    public function terms(): array
    {
        return Semester::query()
            ->with('session:id,label')
            ->orderByDesc('starts_on')
            ->limit(40)
            ->get(['id', 'session_id', 'position'])
            ->map(fn (Semester $term): array => [
                'value' => $term->id,
                'label' => ($term->session?->label ?? 'Session').': semester '.$term->position,
            ])
            ->all();
    }

    private function programme(CurriculumCourse $entry): string
    {
        $programme = $entry->curriculum?->programme?->name;

        return trim(($programme ?? 'Programme').' v'.$entry->curriculum?->version, ' v');
    }
}
