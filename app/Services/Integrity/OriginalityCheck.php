<?php

namespace App\Services\Integrity;

use App\Contracts\Integrity\OriginalityCapabilities;
use App\Contracts\Integrity\OriginalityChecker;
use App\Contracts\Integrity\OriginalityComparison;
use App\Contracts\Integrity\OriginalityIndex;
use App\Contracts\Integrity\OriginalityScript;
use App\Enums\Assessment\OriginalityCoverage;
use App\Enums\Assessment\OriginalityState;
use App\Models\Assignment;
use App\Models\OriginalityReport;
use App\Models\Submission;
use App\Models\SubmissionVersion;
use Throwable;

/**
 * Runs one originality check over one hand-in and records what the engine concluded.
 *
 * Three states are recorded rather than a number alone. `pending` says a check was asked for and has not
 * finished, `unsupported` says the operator asked for an engine this installation cannot run, and
 * `failed` says it tried and stopped. A marker reading the desk is therefore never handed silence in
 * place of an answer, and none of them is a verdict about a student.
 *
 * The comparison set is assembled by OriginalityCohort, which is where the assignment-and-offering
 * boundary lives; this class decides what to do with the signatures it returns.
 */
final class OriginalityCheck
{
    /** Matches written per report; a marker reads the worst few, not a whole cohort. */
    private const SHOWN = 20;

    /** Cohort members named in the findings before the list is cut short. */
    private const TRACED = 25;

    public function __construct(
        private ScriptExtraction $scripts,
        private OriginalityEngines $engines,
        private OriginalityCohort $cohort,
        private OriginalityRecords $records,
    ) {}

    /**
     * @return OriginalityReport|null null only when this installation does not check at all
     */
    public function run(SubmissionVersion $version): ?OriginalityReport
    {
        $checker = $this->engines->select();
        $assignment = Submission::find($version->submission_id)?->assignment;
        $offering = $assignment?->item->gradebook->offering_id ?? null;

        if ($checker === null || $assignment === null || $offering === null) {
            return null;
        }

        $report = $this->records->open($version, $assignment, $offering, $checker->engine());
        $powers = $checker->capabilities();

        if (! $checker->available()) {
            $this->records->settle($report, OriginalityState::Unsupported, null, $this->refused($powers), []);

            return $report;
        }

        try {
            $this->assess($report, $version, $assignment, $offering, $checker, $powers);
        } catch (Throwable $exception) {
            $this->records->settle($report, OriginalityState::Failed, null, $this->broken($powers, $exception, $report), []);
        }

        return $report;
    }

    /**
     * Records that a check could not be completed, with the reason readable on the desk.
     *
     * Used when the worker itself gave up. A fingerprint already on file is kept so the cohort work is not
     * thrown away by one failure.
     */
    public function abandon(SubmissionVersion $version, string $reason): void
    {
        $assignment = Submission::find($version->submission_id)?->assignment;
        $offering = $assignment?->item->gradebook->offering_id ?? null;

        if ($assignment === null || $offering === null) {
            return;
        }

        $report = $this->records->open($version, $assignment, $offering, $this->engines->select()?->engine() ?? 'unconfigured');
        $this->records->settle($report, OriginalityState::Failed, null, [
            'note' => 'The check stopped before it finished: '.$reason,
            'ai_screening' => 'not_offered',
            'index' => $report->index(),
            'cohort' => ['members' => 0],
        ], []);
    }

    private function assess(
        OriginalityReport $report,
        SubmissionVersion $version,
        Assignment $assignment,
        string $offering,
        OriginalityChecker $checker,
        OriginalityCapabilities $powers,
    ): void {
        $cohort = $this->cohort->signatures($version, $assignment, $offering, $checker);
        $script = $this->scripts->read($version, $cohort['attachments'][$version->id] ?? []);
        $index = $checker->index($script);
        $comparison = $checker->compare($script, $index, $cohort['indexes']);

        $this->records->settle(
            $report,
            $this->state($script, $comparison),
            $comparison->score,
            $this->findings($script, $index, $comparison, $powers, count($cohort['indexes'])),
            array_slice($comparison->pairs, 0, self::SHOWN),
        );
    }

    /**
     * Anything short of "the whole cohort was readable as wording" is said as much.
     *
     * A scoreless report on a lone hand-in is still `checked`: there was nothing to match, which is a
     * complete answer to the question, not a gap in the work.
     */
    private function state(OriginalityScript $script, OriginalityComparison $comparison): OriginalityState
    {
        if ($script->coverage !== OriginalityCoverage::Text || $comparison->partial()) {
            return OriginalityState::Partial;
        }

        return OriginalityState::Checked;
    }

    /** @return array<string, mixed> */
    private function findings(
        OriginalityScript $script,
        OriginalityIndex $index,
        OriginalityComparison $comparison,
        OriginalityCapabilities $powers,
        int $members,
    ): array {
        return [
            'coverage' => $script->coverage->value,
            'identity' => $script->identity,
            'index' => $index->stored(),
            'files' => $script->files,
            'limitation' => $powers->limitation,
            'ai_screening' => 'not_offered',
            'note' => $comparison->note,
            'cohort' => [
                'members' => $members,
                'unmeasured' => array_slice($comparison->unmeasured, 0, self::TRACED),
                'skipped' => array_slice($comparison->skipped, 0, self::TRACED),
            ],
        ];
    }

    /** @return array<string, mixed> */
    private function refused(OriginalityCapabilities $powers): array
    {
        return [
            'limitation' => $powers->limitation,
            'ai_screening' => 'not_offered',
            'cohort' => ['members' => 0],
        ];
    }

    /** @return array<string, mixed> */
    private function broken(OriginalityCapabilities $powers, Throwable $exception, OriginalityReport $report): array
    {
        return [
            'limitation' => $powers->limitation,
            'note' => 'The check stopped before it finished: '.$exception->getMessage(),
            'ai_screening' => 'not_offered',
            'index' => $report->index(),
            'cohort' => ['members' => 0],
        ];
    }
}
