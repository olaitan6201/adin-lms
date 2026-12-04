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

    /**
     * Short headings for the whole sheet, numbered where several items share one word — five
     * assignments read Assign. 1 to Assign. 5 instead of five identical columns.
     *
     * @param  list<string>  $titles
     * @return list<string>
     */
    public function shorts(array $titles): array
    {
        $shorts = array_map(fn (string $title): string => $this->short($title), $titles);
        $counts = array_count_values($shorts);
        $seen = [];
        foreach ($shorts as $index => $short) {
            if ($counts[$short] > 1) {
                $seen[$short] = ($seen[$short] ?? 0) + 1;
                $shorts[$index] = $short.' '.$seen[$short];
            }
        }

        return $shorts;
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
