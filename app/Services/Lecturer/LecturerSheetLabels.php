<?php

namespace App\Services\Lecturer;

use App\Models\Offering;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * The score sheet's column headings and card subtitle. The first word of each item title, clipped at
 * six characters, keeps a column reading "Assign. /20" beside its ceiling the way the prototype does.
 */
final class LecturerSheetLabels
{
    public function short(string $title): string
    {
        $word = Str::of($title)->before(' ')->before('-')->before('/');

        return $word->length() > 6 ? $word->substr(0, 6).'.' : (string) $word;
    }

    /** @param list<array<string, string>> $columns */
    public function subtitle(Offering $offering, array $columns): string
    {
        $code = $offering->curriculumCourse?->course?->code ?? 'Course';
        $titles = Collection::make($columns)
            ->map(fn (array $column): string => Str::lcfirst($column['title']))
            ->all();

        if ($titles === []) {
            return $code;
        }

        $last = array_pop($titles);

        return $code.' · '.($titles === [] ? $last : implode(', ', $titles).' and '.$last);
    }
}
