<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Services\Authority\ScopedAuthority;
use App\Services\Portal\PortalPlacementHandover;
use App\Services\Portal\PortalReader;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Validator;

#[Signature('portal:placements {--registrar= : Account UUID whose registrar authority files the review items} {--dry-run : Report what would be handed without queueing a review item}')]
#[Description('Hand the portal\'s current registrations to the placement review queue')]
class HandoverPortalPlacements extends Command
{
    /** Review items named in full before the rest are counted, which keeps a long gap list readable. */
    private const NAMED = 12;

    /**
     * Execute the console command.
     */
    public function handle(PortalReader $reader, ScopedAuthority $authority, PortalPlacementHandover $handover): int
    {
        if (! $reader->available()) {
            $this->error('Cannot read the academic portal feed because '.$reader->reasonUnavailable().'.');

            return self::FAILURE;
        }

        $actor = $this->actor($authority);
        if ($actor === null) {
            return self::FAILURE;
        }

        $preview = (bool) $this->option('dry-run');

        try {
            $outcome = $handover->hand($actor, ! $preview);
        } catch (QueryException $unreadable) {
            // Only the feed connection is this command's business. A query failure against these registers is a
            // defect in the handover, and a report that blamed the portal would hide it.
            if ($unreadable->getConnectionName() !== $reader->connectionName()) {
                throw $unreadable;
            }

            $this->error('The published registrations could not be read: '.$unreadable->getMessage());

            return self::FAILURE;
        }

        $this->report($outcome, $preview);

        return self::SUCCESS;
    }

    /**
     * The account the operator named, refused before a row is read when it holds no registrar authority.
     *
     * The queue the items land in weighs the same authority on every write, so this states up front whose name the
     * review items carry rather than stopping partway through a run with half the feed handed.
     */
    private function actor(ScopedAuthority $authority): ?User
    {
        $validator = Validator::make([
            'registrar' => $this->option('registrar'),
        ], [
            'registrar' => ['required', 'uuid'],
        ], [
            'registrar.required' => 'Name the account the review items are filed under: --registrar=<account uuid>.',
        ]);
        if ($validator->fails()) {
            $this->error($validator->errors()->first());

            return null;
        }

        $actor = User::query()->find($this->option('registrar'));
        if ($actor === null) {
            $this->error('No account holds that identifier.');

            return null;
        }

        if (! $authority->registrarAllows($actor)) {
            $this->error('That account holds no registrar authority over these registers, which is what places a registration for review.');

            return null;
        }

        return $actor;
    }

    /**
     * @param  array{queued: int, current: int, retired: int, gaps: list<string>}  $outcome
     */
    private function report(array $outcome, bool $preview): void
    {
        $this->components->info($preview
            ? 'Portal registrations read: no review item was queued.'
            : 'Portal registrations handed to the placement review queue.');
        $this->line($this->tally($outcome, $preview));

        if ($outcome['retired'] > 0) {
            $this->line('The handover covers registrations the portal holds open; '.$outcome['retired']
                .' the portal has dated a close to are history these registers do not rewrite.');
        }

        $this->gaps($outcome['gaps']);
        $this->line('The review items are read at '.route('admin.placements.index').'.');
    }

    /**
     * @param  array{queued: int, current: int, retired: int, gaps: list<string>}  $outcome
     */
    private function tally(array $outcome, bool $preview): string
    {
        return $outcome['queued'].' '.($preview ? 'would hand' : 'handed').' for review, '
            .$outcome['current'].' already the newest item the queue holds, '
            .count($outcome['gaps']).' left standing for a person.';
    }

    /**
     * @param  list<string>  $gaps
     */
    private function gaps(array $gaps): void
    {
        if ($gaps === []) {
            return;
        }

        $this->components->warn('Registrations this handover left for a person:');
        foreach (array_slice($gaps, 0, self::NAMED) as $gap) {
            $this->line('  '.$gap);
        }

        $more = count($gaps) - self::NAMED;
        if ($more > 0) {
            $this->line('  and '.$more.' more the same run left standing.');
        }
    }
}
