<?php

namespace App\Services\Academics;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The session and semester currently running, derived from the calendar: the
 * most recently started session, and the term whose dates contain today.
 */
final class AcademicPeriod
{
    /** @return array{year: string, semester: string, session_id: string, position: int}|null */
    public function current(): ?array
    {
        if (! Schema::hasTable('academic_sessions') || ! Schema::hasTable('semesters')) {
            return null;
        }

        $session = DB::table('academic_sessions')
            ->orderByDesc('starts_on')
            ->orderByDesc('id')
            ->first(['id', 'label']);

        if ($session === null) {
            return null;
        }

        $term = DB::table('semesters')
            ->where('session_id', $session->id)
            ->orderByRaw('case when starts_on <= current_date and ends_on >= current_date then 0 else 1 end')
            ->orderBy('starts_on')
            ->first(['position']);
        $position = (int) ($term->position ?? 1);

        return [
            'session_id' => $session->id,
            'year' => $session->label,
            'semester' => $this->name($position),
            'position' => $position,
        ];
    }

    public function name(int $position): string
    {
        return match ($position) {
            1 => 'First Semester',
            2 => 'Second Semester',
            3 => 'Third Semester',
            default => "Semester {$position}",
        };
    }
}
