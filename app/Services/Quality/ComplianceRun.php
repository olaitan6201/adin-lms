<?php

namespace App\Services\Quality;

use App\Enums\QualityRunState;
use App\Models\QualityRun;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

/**
 * Runs the compliance checks the catalogue and delivery rules can prove, then stores the run and
 * its ledger. A run header is committed first so an interrupted run stays visible as `running`
 * instead of disappearing, and the desk only reads back runs that finished.
 */
final class ComplianceRun
{
    private const RETRIES = 3;

    public function __construct(
        private readonly CatalogueChecks $catalogue,
        private readonly DeliveryChecks $delivery,
        private readonly QualityScope $scope,
        private readonly QualityLedger $ledger,
        private readonly QualityAuditTrail $audit,
    ) {}

    public function execute(User $actor): QualityRun
    {
        $rows = [...$this->catalogue->rows(), ...$this->delivery->rows()];
        $run = $this->open($actor);
        $findings = DB::transaction(function () use ($run, $rows, $actor): array {
            $this->ledger->record($run, $rows);
            $moved = $this->ledger->apply($run, $rows, $actor);
            $this->complete($run);

            return $moved;
        }, self::RETRIES);

        $this->audit->run($actor, $run, $rows);
        $this->audit->findings($actor, ...$findings);

        return $run;
    }

    private function complete(QualityRun $run): void
    {
        $run->forceFill(['state' => QualityRunState::Completed, 'completed_at' => now()])->save();
    }

    private function open(User $actor): QualityRun
    {
        $attempt = 0;

        while (true) {
            try {
                return QualityRun::forceCreate([
                    'sequence' => (int) QualityRun::query()->max('sequence') + 1,
                    'scope' => $this->scope->label(),
                    'state' => QualityRunState::Running,
                    'actor_id' => $actor->id,
                ]);
            } catch (QueryException $collision) {
                if (++$attempt >= self::RETRIES) {
                    throw $collision;
                }
            }
        }
    }
}
