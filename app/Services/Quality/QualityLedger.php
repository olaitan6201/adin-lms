<?php

namespace App\Services\Quality;

use App\Enums\QualityCheckState;
use App\Enums\QualityFindingState;
use App\Models\QualityFinding;
use App\Models\QualityRun;
use App\Models\User;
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

        foreach ($rows as $row) {
            DB::table('quality_check_results')->insert([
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
            ]);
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

        foreach ($this->failed($rows) as $row) {
            $existing = QualityFinding::query()->where('check_code', $row->code->value)
                ->where('subject_key', $row->subjectKey)->first();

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
