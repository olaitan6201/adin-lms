<?php

namespace App\Services\Portal;

/**
 * Makes an exported portal view script runnable by the account that will read it.
 *
 * The export declares all 21 views as `DEFINER=\`myyoujmp\`@\`localhost\` SQL SECURITY DEFINER`. That
 * account exists on the institution's server and nowhere else, so every view would fail at query time
 * with MySQL error 1449 on a local reference copy. Recreating the account and leaving the views
 * definer-scoped would instead make each view an object that hands its definer's privileges to whoever
 * selects from it — a privilege grant the LMS would have to police forever. Rewriting to invoker scope
 * removes the phantom account and makes the read-only posture real: a view can never exceed the
 * caller's own SELECT. The cost is that the reader also needs SELECT on the base schema, which is
 * correct for a reference copy and a reason this stays a developer-machine feed.
 *
 * The script also names the base schema it reads, on every table it selects from, so a developer
 * rebuilding the copy learns the name from the dump rather than configuring it: {@see bases()} reads it
 * back out. Nothing else in this installation ever needs it — the published views are the feed.
 */
final class PortalViewDdl
{
    /**
     * One exported statement is not SQL at all. Its first UNION branch reads
     * `CASE \`role_code\` ELSE \`u\`.\`role\` AS \`end\` END` — a CASE with no WHEN — and projects three
     * columns against the second branch's nine, so neither MySQL nor MariaDB can create it. The view's
     * own stand-in table in the same export lists the nine columns it was meant to produce, which is
     * what the replacement below returns.
     */
    public const BROKEN_VIEW = 'staff_role_assignments';

    /** The collation every text projection of the authored view is written in. */
    public const PIN = 'utf8mb4_unicode_ci';

    /** Where the authored branch reads, left open here because the export says: see {@see bases()}. */
    private const BASE = '{{base}}';

    private const PATTERN = '/CREATE\s+(?:OR\s+REPLACE\s+)?(?:ALGORITHM\s*=\s*\w+\s+)?'
        .'(?:DEFINER\s*=\s*(?:`[^`]*`|\'[^\']*\'|"[^"]*"|[^\s])+'.
        '(?:\s*@\s*(?:`[^`]*`|\'[^\']*\'|"[^"]*"|[^\s])+)?\s+)?'
        .'(?:SQL\s+SECURITY\s+(?:DEFINER|INVOKER)\s+)?VIEW\s+`(?P<view>[A-Za-z0-9_]+)`\s+AS\s+'
        .'(?P<body>.*?)\s*;/is';

    /**
     * The intended first branch: one institutional role per non-applicant portal account. The adviser
     * branch is kept as exported, which is why both halves are written out here.
     *
     * Every text projection names PIN. The export was written by a server whose connection collation is
     * the utf8mb4 default of its own engine, while the reference copy's columns are utf8mb4_unicode_ci, so
     * an unqualified UNION mixes collations between the two branches and MySQL refuses to read the view at
     * all (error 1271). Pinning both sides to the collation this loader creates the schema in makes the
     * view readable whatever account and client settings query it.
     */
    private const AUTHORED_BODY = <<<'SQL'
        SELECT concat('ROLE-USR-', `u`.`id`) collate utf8mb4_unicode_ci AS `assignment_key`,
            concat('STF-', lpad(`u`.`id`, 5, '0')) collate utf8mb4_unicode_ci AS `staff_code`,
            lcase(`u`.`role`) collate utf8mb4_unicode_ci AS `role_code`,
            'institution' collate utf8mb4_unicode_ci AS `scope_kind`,
            cast(null as char) collate utf8mb4_unicode_ci AS `scope_code`,
            cast(coalesce(`u`.`created_at`, current_timestamp()) as date) AS `valid_from`,
            cast(NULL as date) AS `valid_to`,
            greatest(1, unix_timestamp(coalesce(`u`.`updated_at`, `u`.`created_at`, current_timestamp())) - 1700000000) AS `source_revision`,
            coalesce(`u`.`updated_at`, `u`.`created_at`, current_timestamp()) AS `last_seen_at`
        FROM `{{base}}`.`users` AS `u`
        WHERE `u`.`role` not in ('applicant', 'student')
        union all
        select concat('ROLE-ADV-', `pca`.`id`) collate utf8mb4_unicode_ci AS `assignment_key`,
            concat('STF-', lpad(`pca`.`user_id`, 5, '0')) collate utf8mb4_unicode_ci AS `staff_code`,
            'course_advisor' collate utf8mb4_unicode_ci AS `role_code`,
            'programme' collate utf8mb4_unicode_ci AS `scope_kind`,
            `p`.`code` collate utf8mb4_unicode_ci AS `scope_code`,
            cast(coalesce(`pca`.`created_at`, current_timestamp()) as date) AS `valid_from`,
            cast(NULL as date) AS `valid_to`,
            greatest(1, unix_timestamp(coalesce(`pca`.`updated_at`, `pca`.`created_at`, current_timestamp())) - 1700000000) AS `source_revision`,
            coalesce(`pca`.`updated_at`, `pca`.`created_at`, current_timestamp()) AS `last_seen_at`
        from (`{{base}}`.`programme_course_advisers` `pca`
            join `{{base}}`.`programmes` `p` on (`p`.`id` = `pca`.`programme_id`))
        SQL;

    /**
     * The base schema the export reads, named by the export itself.
     *
     * Every table a view selects from is qualified with it, and an alias never sits where a FROM or JOIN puts a
     * source, so the only names collected here are the schemas the script depends on. A reference copy has to
     * create whatever the script points at, which is why the name is read out of the dump rather than configured:
     * production is given the views and never needs to know where the portal keeps its own tables.
     *
     * @return list<string> the distinct schemas, in the order the script first names them
     */
    public static function bases(string $sql): array
    {
        $found = preg_match_all('/(?:from|join)\s+\(?`([A-Za-z0-9_]{1,64})`\.`/i', $sql, $matches);

        return $found === false ? [] : array_values(array_unique($matches[1]));
    }

    /**
     * @param  string  $base  the schema the authored branch reads, which is the one {@see bases()} found
     * @return array{sql: string, report: array{views: int, definer_scoped: int, invoker_scoped: int, authored: list<string>, unknown: list<string>}}
     */
    public static function rewrite(string $sql, string $base): array
    {
        $report = ['views' => 0, 'definer_scoped' => 0, 'invoker_scoped' => 0, 'authored' => [], 'unknown' => []];
        $rewritten = preg_replace_callback(self::PATTERN, function (array $match) use (&$report, $base): string {
            $view = $match['view'];
            $report['views']++;
            $report['definer_scoped'] += (int) str_contains($match[0], 'SQL SECURITY DEFINER');

            if ($view === self::BROKEN_VIEW) {
                $report['authored'][] = $view;
                $report['invoker_scoped']++;

                return self::statement($view, str_replace(self::BASE, $base, self::AUTHORED_BODY));
            }

            if (! PortalViewContract::has($view)) {
                $report['unknown'][] = $view;

                return $match[0];
            }

            $report['invoker_scoped']++;

            return self::statement($view, $match['body']);
        }, $sql, -1, $failed);

        if ($failed === false || $rewritten === null) {
            throw new \RuntimeException('The portal view script could not be rewritten.');
        }

        return ['sql' => $rewritten, 'report' => $report];
    }

    private static function statement(string $view, string $body): string
    {
        return "CREATE OR REPLACE ALGORITHM=UNDEFINED SQL SECURITY INVOKER VIEW `{$view}` AS\n".trim($body).';';
    }
}
