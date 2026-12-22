<?php

namespace Tests\Support;

use Illuminate\Support\Facades\File;

/**
 * The view section of a real phpMyAdmin export, kept as the publisher wrote it.
 *
 * Two definitions carry every shape the rewrite has to answer for: a session view the export states correctly, and
 * the adviser view whose `CASE` has no `WHEN` — text neither engine can parse, so the published copy is the only
 * honest input a rewrite test has. A fragment is written to a temporary file as well, because the loader resolves
 * a path rather than a string and a dry run has to be handed something it would accept from an officer.
 */
trait PortalReferenceExport
{
    /** The schema the export reads from, which the dump itself names and no setting repeats. */
    protected const string BASE = 'myyoujmp_portail';

    /** Verbatim from the export, including the CASE with no WHEN that neither engine can parse. */
    protected const string BROKEN = 'CREATE ALGORITHM=UNDEFINED DEFINER=`myyoujmp`@`localhost` SQL SECURITY DEFINER '
        .'VIEW `staff_role_assignments`  AS SELECT concat(\'ROLE-USR-\',`u`.`id`) AS `assignment_key`, '
        .'concat(\'STF-\',lpad(`u`.`id`,5,\'0\')) AS `staff_code`, CASE `role_code` ELSE `u`.`role` AS `end` END '
        .'FROM `myyoujmp_portail`.`users` AS `u` WHERE `u`.`role` not in (\'applicant\',\'student\')union all '
        .'select concat(\'ROLE-ADV-\',`pca`.`id`) AS `assignment_key`  ;';

    protected const string SESSIONS = 'CREATE ALGORITHM=UNDEFINED DEFINER=`myyoujmp`@`localhost` SQL SECURITY DEFINER '
        .'VIEW `academic_sessions`  AS SELECT replace(`s`.`name`,\'/\',\'-\') AS `session_code` '
        .'FROM `myyoujmp_portail`.`academic_sessions` AS `s` ;';

    /** One export fragment, enough for the preview path to resolve a dump file. */
    protected function dump(): string
    {
        $path = (string) tempnam(sys_get_temp_dir(), 'portal-dump-');
        File::put($path, self::SESSIONS);

        return $path;
    }
}
