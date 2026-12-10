<?php

namespace App\Services\Portal;

use Illuminate\Support\Facades\DB;

/**
 * The teaching staff, as far as a feed is allowed to reach.
 *
 * The feed never registers a lecturer. A lecturer row needs a platform account, `users` holds an e-mail address
 * and nothing else, and the integration notes bar matching a person on one, so the only thing --with-lecturers
 * can do is take charge of the department of a staff number a person has already typed on the people desk.
 *
 * A member of staff the portal does not rate for teaching is not a lecturer candidate at all and is left
 * unmentioned. One it does is reported either way, because a feed that quietly leaves a person out is
 * indistinguishable from one that was never given them.
 */
final class PortalStaffWriter
{
    /**
     * @param  bool  $withLecturers  let the feed correct the department of a lecturer the register already holds
     */
    public function write(PortalHydrationRun $run, PortalViewFeed $feed, bool $withLecturers): void
    {
        $feed->walk($run, 'staff', function (PortalHydrationRun $run, PortalRow $row) use ($feed, $withLecturers): void {
            $this->lecturer($run, $feed, $row, $withLecturers);
        });

        $run->record('lecturers');
    }

    private function lecturer(PortalHydrationRun $run, PortalViewFeed $feed, PortalRow $row, bool $withLecturers): void
    {
        $number = $row->required('staff_code');
        if ($row->boolean('teaching_eligible') !== true) {
            return;
        }

        if (! $withLecturers) {
            $run->refuse($row->label().': the portal rates them for teaching. Pass --with-lecturers to let the feed place the department of a lecturer this register already holds.');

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

        if (! DB::table('lecturers')->where('staff_number', $number)->exists()) {
            $run->refuse($row->label().': no lecturer here holds that staff number, and registering one belongs to a person on the people desk.');

            return;
        }

        $run->place($row->view, 'lecturers', ['staff_number' => $number], ['department_id' => $department]);
    }
}
