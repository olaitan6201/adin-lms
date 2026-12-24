<?php

namespace App\Services\Quality;

use App\Enums\QualityCheckState;
use App\Enums\QualityFindingState;
use App\Models\QualityFinding;
use App\Models\QualityRun;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Writes the persisted ledger for one compliance run: the evidence row proving each check and
 * the findings derived from the failed ones. History is never rewritten — a repeated failure
 * only records a fresh sighting, and a failure that returns after closure reopens the finding.
 */
final class QualityLedger
{
    /** @param list<CheckRow> $rows */
    public function record(QualityRun $run, array $rows): void
    {
        $moment = now();

        $evidence = array_map(fn (CheckRow $row): array => [
            'id' => (string) str()->uuid(),
            'run_id' => $run->id,
            'check_code' => $row->code->value,
            'state' => $row->state->value,
            'subject_key' => $row->subjectKey,
            'course_label' => $row->courseLabel,
            'area' => $row->code->area(),
            'rule' => $row->code->rule(),
            'evidence' => $row->evidence,
            'created_at' => $moment,
            'updated_at' => $moment,
        ], $rows);

        foreach (array_chunk($evidence, 500) as $page) {
            DB::table('quality_check_results')->insert($page);
        }
    }

    /**
     * @param  list<CheckRow>  $rows
     * @return array{list<QualityFinding>, list<QualityFinding>} newly raised findings and reopened ones
     */
    public function apply(QualityRun $run, array $rows, User $actor): array
    {
        $raised = [];
        $reopened = [];
        $failures = $this->failed($rows);
        $held = $this->held($failures);

        foreach ($failures as $row) {
            $existing = $held->get($this->identity($row->code->value, $row->subjectKey));

            if ($existing === null) {
                $raised[] = $this->raise($run, $row, $actor);

                continue;
            }

            if ($this->reattach($run, $existing)) {
                $reopened[] = $existing;
            }
        }

        return [$raised, $reopened];
    }

    /**
     * The findings these failures could belong to, read once and held.
     *
     * Asking per failure meant one read inside the write transaction for every check that failed, so a run widened
     * its lock window as the estate grew. Locked together in subject order, a second run cannot raise the same
     * finding beside the first: it waits, then reads the row the first committed.
     *
     * @param  list<CheckRow>  $rows  @return Collection<string, QualityFinding>
     */
    private function held(array $rows): Collection
    {
        if ($rows === []) {
            return collect();
        }

        return QualityFinding::query()
            ->whereIn('subject_key', array_values(array_unique(array_column($rows, 'subjectKey'))))
            ->orderBy('subject_key')
            ->lockForUpdate()
            ->get()
            ->keyBy(fn (QualityFinding $finding): string => $this->identity($finding->check_code->value, $finding->subject_key));
    }

    private function identity(string $code, string $subjectKey): string
    {
        return $code.':'.$subjectKey;
    }

    /** @param list<CheckRow> $rows @return list<CheckRow> */
    private function failed(array $rows): array
    {
        return array_values(array_filter($rows, fn (CheckRow $row): bool => $row->state === QualityCheckState::Fail));
    }

    private function raise(QualityRun $run, CheckRow $row, User $actor): QualityFinding
    {
        $moment = now();

        return QualityFinding::forceCreate([
            'check_code' => $row->code,
            'subject_key' => $row->subjectKey,
            'title' => $row->code->findingTitle(),
            'severity' => $row->code->severity(),
            'state' => QualityFindingState::Open,
            'course_label' => $row->courseLabel,
            'owner_id' => $row->ownerId,
            'raised_by' => $actor->id,
            'first_recorded_at' => $moment,
            'last_seen_at' => $moment,
            'last_run_id' => $run->id,
        ]);
    }

    private function reattach(QualityRun $run, QualityFinding $finding): bool
    {
        $closed = $finding->state === QualityFindingState::Resolved;
        $finding->forceFill([
            'last_seen_at' => now(),
            'last_run_id' => $run->id,
            'state' => $closed ? QualityFindingState::Open : $finding->state,
            'resolved_at' => $closed ? null : $finding->resolved_at,
            'resolved_by' => $closed ? null : $finding->resolved_by,
        ])->save();

        return $closed;
    }
}
