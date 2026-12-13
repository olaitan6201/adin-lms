<?php

namespace App\Console\Commands;

use App\Services\Portal\ImportPortalReferenceDumps;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use RuntimeException;

#[Signature('portal:load-reference {--portail= : Path to the portal base-schema dump (.sql or .zip)} {--portalro= : Path to the portal view dump (.sql or .zip)} {--dry-run : Report what would be loaded without touching the server}')]
#[Description('Build the local portal reference so the academic feed has something to read')]
class LoadPortalReference extends Command
{
    /**
     * Execute the console command.
     */
    public function handle(ImportPortalReferenceDumps $loader): int
    {
        try {
            $receipt = $loader->load($this->option('portail'), $this->option('portalro'), (bool) $this->option('dry-run'));
        } catch (RuntimeException $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        }

        $this->components->info("Portal reference loaded into {$receipt['schemas']['view']} from {$receipt['schemas']['source']}.");
        $this->table(
            ['Check', 'Result'],
            $this->rows($receipt)
        );

        if (($receipt['credentials_shared'] ?? false) === true) {
            $this->line('Give the portal connection its own PORTAL_USERNAME and PORTAL_PASSWORD, so portal:hydrate reads the feed on a read-only account.');
        }

        return self::SUCCESS;
    }

    /**
     * @param  array<string, mixed>  $receipt
     * @return list<array<int, string>>
     */
    private function rows(array $receipt): array
    {
        $rewrite = (array) $receipt['rewrite'];
        $rows = [
            ['Views rewritten', "{$rewrite['views']} ({$rewrite['definer_scoped']} were definer-scoped, now {$rewrite['invoker_scoped']} invoker-scoped)"],
            ['Statements authored', implode(', ', (array) $rewrite['authored']) ?: 'none'],
        ];

        if (($receipt['writes'] ?? false) !== true) {
            $rows[] = ['Writes', 'dry run — nothing was loaded'];
            $rows[] = ['Account', (string) $receipt['account']];

            return $rows;
        }

        $verified = (array) $receipt['verified'];
        $counts = (array) $verified['rows'];
        $rows[] = ['Views resolvable', "{$verified['views']}/".count($counts)];
        $rows[] = ['Outside invoker scope', (string) $verified['not_invoker']];
        $rows[] = ['Rows read', number_format(array_sum($counts))];
        $rows[] = ['Empty views', implode(', ', (array) $verified['empty']) ?: 'none'];
        $rows[] = ['Account', (string) $receipt['account']];

        return $rows;
    }
}
