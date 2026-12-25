<?php

namespace Tests\Feature\Insights;

use Illuminate\Support\Facades\DB;

/**
 * How the learner's desk words the two things it borrows from the calendar: the units the register adds up, and
 * the semester the lead sentence names.
 *
 * @see StudentDeskReads
 */
trait StudentDeskPhrases
{
    /**
     * The credit units as the desk prints them: the exact sum of the course credit columns with the stored
     * fractional padding removed, so four three-unit courses read as "12" rather than "12.000000".
     *
     * @param  array<string, string>  $credits
     */
    private function deskUnits(array $credits): string
    {
        $sum = 0.0;

        foreach ($credits as $credit) {
            $sum += (float) $credit;
        }

        return rtrim(rtrim(sprintf('%.6F', $sum), '0'), '.') ?: '0';
    }

    /** The semester the calendar says is running, in the words the landing sentence uses. */
    private function deskSpan(): string
    {
        $session = DB::table('academic_sessions')->where('starts_on', '<=', now()->toDateString())
            ->orderByDesc('starts_on')->orderBy('id')->first(['id', 'label'])
            ?: DB::table('academic_sessions')->orderBy('starts_on')->orderBy('id')->first(['id', 'label']);

        if ($session === null) {
            return '';
        }

        $position = (int) (DB::table('semesters')->where('session_id', $session->id)
            ->orderByRaw('case when starts_on <= current_date and ends_on >= current_date then 0 else 1 end')
            ->orderBy('starts_on')->value('position') ?? 1);

        return ' for the '.$session->label.' '.strtolower(match ($position) {
            1 => 'First Semester',
            2 => 'Second Semester',
            3 => 'Third Semester',
            default => "Semester {$position}",
        });
    }
}
