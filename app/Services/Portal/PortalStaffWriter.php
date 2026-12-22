<?php

namespace App\Services\Portal;

use Illuminate\Support\Facades\DB;

/**
 * The teaching staff, as far as a feed is allowed to reach.
 *
 * The feed never registers a lecturer. A lecturer row needs a platform account, `users` holds an e-mail address
 * and nothing else, and the integration notes bar matching a person on one, so a staff record can only ever be
 * read here — registering the person belongs to whoever sits at the people desk.
 *
 * Both staff attributes this view publishes are derived rather than recorded. `teaching_eligible` answers whether
 * the person appears as an adviser on any programme at all, and `primary_department_code` is the first department
 * code among the programmes they advise: an alphabetical minimum, not an organisational fact. A lecturer's
 * department in these registers is the record a person typed, so an inference built on neither is reported beside
 * it for an officer to confirm and is never written over it. A member of staff the portal does not rate for
 * teaching is not a lecturer candidate at all and is left unmentioned. One it does is reported whether or not
 * --with-lecturers was passed, because a feed that quietly leaves a person out is indistinguishable from one that
 * was never given them.
 */
final class PortalStaffWriter
{
    /**
     * @param  bool  $withLecturers  read the department the roster infers for a lecturer the register already holds
     */
    public function write(PortalHydrationRun $run, PortalViewFeed $feed, bool $withLecturers): void
    {
        $feed->walk($run, 'staff', function (PortalHydrationRun $run, PortalRow $row) use ($feed, $withLecturers): void {
            $this->lecturer($run, $feed, $row, $withLecturers);
        });
    }

    private function lecturer(PortalHydrationRun $run, PortalViewFeed $feed, PortalRow $row, bool $withLecturers): void
    {
        $number = $row->required('staff_code');
        if ($row->boolean('teaching_eligible') !== true) {
            return;
        }

        if (! $withLecturers) {
            $run->refuse($row->label().': the portal rates them for teaching because it holds them as an adviser on'
                .' a programme. Pass --with-lecturers to read the department the same roster infers for a lecturer'
                .' this register already holds.');

            return;
        }

        $code = PortalHydrationValues::text($row->optional('primary_department_code'));
        if ($code === null) {
            $run->refuse($row->label().': the portal names no primary department, and the feed will not choose one.');

            return;
        }

        $department = $feed->refer($run, $row, 'departments', ['code' => $code]);
        if ($department === null) {
            return;
        }

        $held = DB::table('lecturers')->where('staff_number', $number)->value('department_id');
        if ($held === null) {
            $run->refuse($row->label().': no lecturer here holds that staff number, and registering one belongs to a'
                .' person on the people desk.');

            return;
        }

        $run->refuse($this->claim($row, $code, (string) $held));
    }

    /**
     * The department the roster infers, how it is inferred, and the one the register holds — so an officer reads
     * that the two were weighed before deciding which record to keep. Where they agree there is nothing to settle,
     * and the line says so rather than asking for a confirmation nobody owes.
     */
    private function claim(PortalRow $row, string $code, string $held): string
    {
        $own = (string) DB::table('departments')->where('id', $held)->value('code');
        $settled = $own === $code
            ? 'and the register holds the same department, so the inference asks for nothing'
            : 'while the register holds '.($own === '' ? 'a department the feed cannot name' : $own)
                .'. The feed leaves that record standing; a person settles it on the people desk';

        return $row->label().': the feed infers '.$code.' as their primary department, which is the first code among'
            .' the programmes the portal holds them on, '.$settled.'.';
    }
}
