<?php

namespace App\Console\Commands;

use App\Services\Portal\PortalHydration;
use App\Services\Portal\PortalHydrationLedger;
use App\Services\Portal\PortalHydrationReceipt;
use App\Services\Portal\PortalReader;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

#[Signature('portal:hydrate {--view= : Stop after the pass that publishes this portal view, keeping the passes it depends on} {--limit= : Read at most this many rows from each view} {--dry-run : Report what the load would do without writing a row} {--with-lecturers : Let the feed correct the department of a lecturer the register already holds}')]
#[Description('Move the institutional portal feed into the academic registers')]
class HydratePortalAcademicRecords extends Command
{
    /**
     * Execute the console command.
     */
    public function handle(PortalReader $reader, PortalHydration $hydration): int
    {
        if (! $reader->available()) {
            $this->error('Cannot read the academic portal feed because '.$reader->reasonUnavailable().'.');

            return self::FAILURE;
        }

        if ($this->invalidOptions()) {
            return self::FAILURE;
        }

        $preview = (bool) $this->option('dry-run');
        $through = $this->option('view') === null ? null : (string) $this->option('view');
        $cap = $this->option('limit') === null ? null : (int) $this->option('limit');
        $lecturers = (bool) $this->option('with-lecturers');

        try {
            $ledger = $hydration->run(
                writes: ! $preview,
                withLecturers: $lecturers,
                through: $through,
                limit: $cap,
            );
        } catch (QueryException $unreadable) {
            // Only the reference connection is this command's business. A query failure against the
            // registers is a defect in the load, and a receipt that blamed the dump would hide it.
            if ($unreadable->getConnectionName() !== $reader->connectionName()) {
                throw $unreadable;
            }

            $this->error('The portal reference could not be read: '.$unreadable->getMessage());
            $this->line('Build it with php artisan portal:load-reference --portail=<dump> --portalro=<dump>.');

            return self::FAILURE;
        }

        $this->report(PortalHydrationReceipt::read($ledger, $preview, $through, $cap), $preview);

        return self::SUCCESS;
    }

    /**
     * Whether the operator asked for something the feed cannot do, reported once rather than after a walk.
     */
    private function invalidOptions(): bool
    {
        $validator = Validator::make([
            'view' => $this->option('view'),
            'limit' => $this->option('limit'),
        ], [
            'view' => ['nullable', 'string', Rule::in(PortalHydration::views())],
            'limit' => ['nullable', 'integer', 'min:1'],
        ], [
            'view.in' => 'The academic portal feed does not hydrate that view. Stop after one of: :values.',
            'limit.min' => 'Read at least one row per view, or drop --limit to read the whole view.',
        ]);

        if (! $validator->fails()) {
            return false;
        }

        $this->error($validator->errors()->first());

        return true;
    }

    private function report(PortalHydrationReceipt $receipt, bool $preview): void
    {
        $this->components->info($receipt->headline());
        if ($receipt->rows() === []) {
            $this->line('The feed published no record, so no target table moved.');
        } else {
            $this->table(['Target', 'Created', 'Updated', 'Skipped'], $receipt->rows());
        }

        $this->line($receipt->summary());
        $this->refusals($receipt);

        if (! $preview) {
            $this->line('Reconciliations are filed in the audit trail under '.PortalHydrationLedger::SUBJECT.'.');
        }
    }

    private function refusals(PortalHydrationReceipt $receipt): void
    {
        $refusals = $receipt->refusals();
        if ($refusals['lines'] === []) {
            return;
        }

        $this->components->warn('Records the feed left alone:');
        foreach ($refusals['lines'] as $line) {
            $this->line('  '.$line);
        }

        if ($refusals['more'] > 0) {
            $this->line('  and '.$refusals['more'].' more the same run refused.');
        }
    }
}
