<?php

namespace App\Services\Integrity;

use App\Contracts\Integrity\OriginalityChecker;
use App\Contracts\Integrity\OriginalityIndex;
use App\Contracts\Integrity\OriginalityPair;
use App\Enums\Assessment\OriginalityState;
use App\Models\Assignment;
use App\Models\File;
use App\Models\OriginalityMatch;
use App\Models\OriginalityReport;
use App\Models\SubmissionVersion;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * The originality ledger: one report row per hand-in, the matched pairs under it, and the fingerprints
 * that let the next check skip work.
 *
 * A result is replaced rather than appended because an originality report is evidence a marker reads, not
 * an outcome that is appealed. The engine identifier and the limitation it stated travel with the row, so
 * a number written under an older configuration can still be attributed. Every write goes through here so
 * a report and its matches never disagree.
 */
final class OriginalityRecords
{
    public function __construct(private ScriptExtraction $scripts) {}

    /**
     * Claims the row for a run in progress.
     *
     * The previous verdict is withdrawn the moment a check starts: if the worker dies halfway, the desk
     * reads `pending` rather than a stale score that no longer describes the file behind it.
     */
    public function open(SubmissionVersion $version, Assignment $assignment, string $offering, string $engine): OriginalityReport
    {
        $scope = [
            'submission_version_id' => $version->id,
            'assignment_id' => $assignment->id,
            'offering_id' => $offering,
            'engine' => $engine,
        ];
        $report = OriginalityReport::where('submission_version_id', $version->id)->first();

        if ($report !== null) {
            $report->forceFill($scope)->save();

            return $report;
        }

        return OriginalityReport::forceCreate($scope + [
            'state' => OriginalityState::Pending,
            'score' => null,
            'findings' => null,
            'checked_at' => null,
        ]);
    }

    /**
     * @param  array<string, mixed>  $findings
     * @param  list<OriginalityPair>  $pairs
     */
    public function settle(
        OriginalityReport $report,
        OriginalityState $state,
        ?int $score,
        array $findings,
        array $pairs,
    ): void {
        DB::transaction(function () use ($report, $state, $score, $findings, $pairs): void {
            $report->forceFill([
                'state' => $state->value,
                'score' => $score,
                'findings' => $findings,
                'checked_at' => $state->scored() ? now() : null,
            ])->save();
            $report->matches()->delete();

            foreach ($pairs as $pair) {
                OriginalityMatch::forceCreate([
                    'report_id' => $report->id,
                    'against_submission_version_id' => $pair->againstVersionId,
                    'score' => $pair->score,
                    'evidence' => [
                        'kind' => $pair->kind,
                        'phrases' => $pair->phrases,
                        'shared_words' => $pair->sharedWords,
                    ],
                ]);
            }
        });
    }

    /**
     * The rows that already speak for these cohort members, read in bulk so one check stays two queries.
     *
     * @param  list<SubmissionVersion>  $members
     * @return Collection<string, OriginalityReport>
     */
    public function standing(array $members): Collection
    {
        if ($members === []) {
            return collect();
        }

        return OriginalityReport::query()
            ->whereIn('submission_version_id', array_map(fn (SubmissionVersion $v): string => $v->id, $members))
            ->get()
            ->keyBy('submission_version_id');
    }

    /**
     * The fingerprint a cohort member already carries, or a freshly read one when its content moved.
     *
     * Reusing is cheap because the stored basis is derived from rows the database already returned: the
     * typed answer and each attached file's checksum. Nothing is opened to decide that a fingerprint from
     * last week still stands.
     *
     * @param  list<File>  $files
     */
    public function fingerprint(
        SubmissionVersion $member,
        OriginalityChecker $checker,
        array $files,
        Assignment $assignment,
        string $offering,
        ?OriginalityReport $report,
    ): OriginalityIndex {
        if ($report === null) {
            $report = $this->open($member, $assignment, $offering, $checker->engine());
        } elseif ($report->engine === $checker->engine()) {
            $stored = OriginalityIndex::fromStored($member->id, $report->index());

            if ($stored->describes($checker->basisFor($this->scripts->identity($member, $files)))) {
                return $stored;
            }
        }

        return $this->read($member, $files, $checker, $report);
    }

    /**
     * Reads a member whose content is new or changed and keeps what the engine produced.
     *
     * A verdict recorded against the older content says nothing about the newer one, so it is withdrawn
     * rather than left beside a fingerprint of different work.
     *
     * @param  list<File>  $files
     */
    private function read(
        SubmissionVersion $member,
        array $files,
        OriginalityChecker $checker,
        OriginalityReport $report,
    ): OriginalityIndex {
        $index = $checker->index($this->scripts->read($member, $files));
        $findings = (array) ($report->findings ?? []);
        $findings['index'] = $index->stored();
        $outdated = $report->state->scored();

        $report->forceFill([
            'engine' => $checker->engine(),
            'findings' => $findings,
            'state' => $outdated ? OriginalityState::Pending : $report->state,
            'score' => $outdated ? null : $report->score,
            'checked_at' => $outdated ? null : $report->checked_at,
        ])->save();

        return $index;
    }
}
