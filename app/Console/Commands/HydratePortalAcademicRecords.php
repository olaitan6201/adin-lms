<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Services\Portal\PortalFeedBoundary;
use App\Services\Portal\PortalFeedUnreadable;
use App\Services\Portal\PortalHydration;
use App\Services\Portal\PortalHydrationLedger;
use App\Services\Portal\PortalHydrationReceipt;
use App\Services\Portal\PortalReader;
use DomainException;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Validator;

#[Signature('portal:hydrate {--view= : Stop after the pass that publishes this portal view, keeping the passes it depends on} {--limit= : Read at most this many rows from each view} {--actor= : File the trail this load writes under a named account, which is who authorised the run rather than what it may write} {--dry-run : Report what the load would do without writing a row} {--with-lecturers : Report the department the roster infers for a lecturer the register already holds} {--strict : Leave a non-zero exit when a view came up short, which the plain run reports as success}')]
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
                actorId: $this->actorId(),
                withLecturers: $lecturers,
                through: $through,
                limit: $cap,
            );
        } catch (QueryException $unreadable) {
            // Only the reference connection is this command's business. A query failure against the
            // registers is a defect in the load, and a receipt that blamed the feed would hide it.
            if ($unreadable->getConnectionName() !== $reader->connectionName()) {
                throw $unreadable;
            }

            return $this->unreadable($reader, $unreadable->getMessage());
        } catch (PortalFeedUnreadable $refused) {
            return $this->unreadable($reader, $refused->getMessage());
        } catch (DomainException $contract) {
            // A row that cannot be described in the shape this installation agreed to read stops the load where it
            // stands: the batches before it are committed, the ones after it are not, and the run's receipts name
            // the walk that broke. This is the feed failing its contract, not an officer owing a desk a decision.
            $this->error('The published portal feed does not answer its contract: '.$contract->getMessage());
            $this->line('The load stopped there, so what the registers already took stands and nothing after it ran.');
            $this->diagnose($reader);

            return self::FAILURE;
        }

        $receipt = PortalHydrationReceipt::read($ledger, $preview, $through, $cap);
        $this->report($receipt, $preview);

        // A view that sealed short of what the portal publishes is a record refusing to load, not a schedule that
        // broke, so the plain run exits 0 and cron stays green over it; a rehearsal and the CI gate ask for the
        // opposite reading by name. Nothing is rolled back either way — only the exit code differs.
        $short = $receipt->short();

        if ((bool) $this->option('strict') && $short !== []) {
            $this->line('Strict mode reads a short walk as a failed run: '.implode(', ', $short).'.');

            return self::FAILURE;
        }

        return self::SUCCESS;
    }

    /**
     * Where the feed itself is the thing that did not answer, said the same way whatever refused: a view that is
     * not there and a host that will not open both leave the operator with the same next step.
     */
    private function unreadable(PortalReader $reader, string $reason): int
    {
        $this->error('The published portal feed could not be read: '.$reason);
        $this->diagnose($reader);

        return self::FAILURE;
    }

    /**
     * Where a refused read actually leaves the operator, stated as the boundary rather than as a build step:
     * this application never publishes the feed, so it cannot be the thing that repairs it.
     */
    private function diagnose(PortalReader $reader): void
    {
        $connection = (array) config('database.connections.'.$reader->connectionName());
        $approved = PortalFeedBoundary::approvedDatabase();

        $this->line('The feed reads connection "'.$reader->connectionName().'" and only the published database'
            .' "'.$approved.'", as '.($connection['username'] ?? 'an unnamed account').' is allowed to.');
        $this->line('Ask the portal publisher to confirm the views resolve in that database, and confirm the'
            .' account holds SELECT there alone: no base table, no write, no DDL.');
        $this->line('A reference copy is the publisher\'s act. This application builds no schema and reads no'
            .' portal base table, so a missing view is answered at the feed and not from here.');
    }

    /**
     * Whether the operator asked for something the feed cannot do, reported once rather than after a walk.
     *
     * A view name is answered by the pipeline rather than by a list held here, so the reason a published view
     * is kept out of the registers reaches the terminal from the one place that decides it.
     */
    private function invalidOptions(): bool
    {
        if ($this->viewHasNoPass()) {
            return true;
        }

        $validator = Validator::make([
            'limit' => $this->option('limit'),
        ], [
            'limit' => ['nullable', 'integer', 'min:1'],
        ], [
            'limit.min' => 'Read at least one row per view, or drop --limit to read the whole view.',
        ]);

        if ($validator->fails()) {
            $this->error($validator->errors()->first());

            return true;
        }

        return $this->unknownActor();
    }

    /**
     * The account the operator named, checked before a row is read.
     *
     * A load filed under nobody is a load nobody authorised, and a mistyped identifier would silently write a
     * trail with an empty actor column. The name carries no permission: hydration writes what the feed holds
     * whoever asked, which is the difference between this and the placement handover's registrar.
     */
    private function unknownActor(): bool
    {
        $named = $this->option('actor');

        if ($named === null) {
            return false;
        }

        $validator = Validator::make(['actor' => $named], ['actor' => ['uuid']], [
            'actor.uuid' => 'Name the account with its identifier: --actor=<account uuid>.',
        ]);

        if ($validator->fails()) {
            $this->error($validator->errors()->first());

            return true;
        }

        if (User::query()->find($named) === null) {
            $this->error('No account holds that identifier.');

            return true;
        }

        return false;
    }

    private function actorId(): ?string
    {
        $named = $this->option('actor');

        return $named === null ? null : (string) $named;
    }

    private function viewHasNoPass(): bool
    {
        $view = $this->option('view');
        if ($view === null) {
            return false;
        }

        try {
            PortalHydration::pass((string) $view);

            return false;
        } catch (DomainException $unhydrated) {
            $this->error($unhydrated->getMessage());
            $this->line('Stop after one of: '.implode(', ', PortalHydration::views()).'.');

            return true;
        }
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
