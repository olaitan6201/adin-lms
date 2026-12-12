<?php

namespace App\Services\Academics;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The session and semester currently running, derived from the calendar: the most recently started session,
 * and the term whose dates contain today.
 *
 * Started is the filter rather than the latest row, because a published calendar lists next session before it
 * begins. Taking the newest start date handed the label to a term nobody is teaching yet, which moved every
 * desk that reads the shared period. A calendar that holds nothing but future sessions has no started row to
 * answer with, so the nearest upcoming one is named instead of leaving the header blank.
 */
final class AcademicPeriod
{
    /** @return array{year: string, semester: string, session_id: string, position: int}|null */
    public function current(): ?array
    {
        if (! Schema::hasTable('academic_sessions') || ! Schema::hasTable('semesters')) {
            return null;
        }

        $session = $this->latestStarted();
        $session ??= DB::table('academic_sessions')
            ->orderBy('starts_on')
            ->orderBy('id')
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

    /**
     * The session most recently begun, or nothing while the calendar holds only future ones. Two rows may cover
     * the same academic year under different spellings, since the portal publishes its own label beside a local
     * one; the register that was listed first keeps naming the period, so an inbound calendar cannot rename a
     * term the desks are already reporting under.
     */
    private function latestStarted(): ?object
    {
        return DB::table('academic_sessions')
            ->where('starts_on', '<=', now()->toDateString())
            ->orderByDesc('starts_on')
            ->orderBy('id')
            ->first(['id', 'label']);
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
