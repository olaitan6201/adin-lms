<?php

namespace App\Services\Integrity;

use App\Enums\Assessment\OriginalityState;
use App\Models\OriginalityMatch;
use App\Models\OriginalityReport;
use App\Models\SubmissionVersion;

/**
 * Puts a stored originality report into the shape a marker reads.
 *
 * Two rules hold here. Nothing that names another learner is produced — a match carries a version
 * identifier, never a name, a matric number or a file title, because the other student's identity is not
 * this report's business. And the wording is written so that a score arrives as evidence: the sentence a
 * marker reads states what was compared and what was not.
 */
final class OriginalityDeskReads
{
    /** How the reader tells a marker what was done to each attached file. */
    private const MODES = [
        'text' => 'Its wording was read',
        'checksum' => 'Matched by file fingerprint only — its wording was not read',
        'oversize' => 'Too large for the engine to open',
        'unreadable' => 'Could not be opened',
    ];

    /**
     * The whole report for one hand-in, as the desk reads it.
     *
     * @return array<string, mixed>
     */
    public function show(SubmissionVersion $version): array
    {
        $report = $this->record($version);

        if ($report === null) {
            return $this->unread($version);
        }

        $findings = (array) ($report->findings ?? []);
        $matches = $this->matches($report);

        return [
            'version' => $version->id,
            'state' => $report->state->value,
            'stateLabel' => $report->state->label(),
            'tone' => $report->state->tone(),
            'score' => $report->score,
            'checkedAt' => $report->checked_at?->toIso8601String(),
            'engine' => $report->engine,
            'coverage' => (string) ($findings['coverage'] ?? 'absent'),
            'limitation' => $findings['limitation'] ?? null,
            'note' => $findings['note'] ?? null,
            'aiScreening' => (string) ($findings['ai_screening'] ?? 'not_offered'),
            'files' => $this->files($findings),
            'cohort' => [
                'members' => (int) ($findings['cohort']['members'] ?? 0),
                'unmeasured' => count((array) ($findings['cohort']['unmeasured'] ?? [])),
                'skipped' => count((array) ($findings['cohort']['skipped'] ?? [])),
            ],
            'matches' => $matches,
            'reading' => $this->reading($report, $findings, $matches),
        ];
    }

    /**
     * One line per hand-in for the marking queue, from a single query over the visible page.
     *
     * Absent versions are left out rather than guessed at: a queue row with no entry has never been
     * checked, which the queue says in its own words.
     *
     * @param  list<string>  $versionIds
     * @return array<string, array<string, mixed>>
     */
    public function summaries(array $versionIds): array
    {
        if ($versionIds === []) {
            return [];
        }

        return OriginalityReport::query()
            ->whereIn('submission_version_id', $versionIds)
            ->get(['submission_version_id', 'state', 'score'])
            ->mapWithKeys(fn (OriginalityReport $report): array => [$report->submission_version_id => [
                'state' => $report->state->value,
                'stateLabel' => $report->state->label(),
                'tone' => $report->state->tone(),
                'score' => $report->score,
                'checked' => $report->state->scored(),
            ]])->all();
    }

    private function record(SubmissionVersion $version): ?OriginalityReport
    {
        return OriginalityReport::where('submission_version_id', $version->id)->first();
    }

    /**
     * The matched pairs, each stated without naming the other learner.
     *
     * A version identifier is carried so the marking queue can connect a match to the row its reader is
     * already entitled to see. Nothing here looks up, joins or renders a name: a page that lists the cohort
     * may label a match, a page that does not must not.
     *
     * @return list<array<string, mixed>>
     */
    private function matches(OriginalityReport $report): array
    {
        return $report->matches()
            ->with('against.submission:id,assignment_id')
            ->get()
            ->filter(fn (OriginalityMatch $match): bool => $match->against?->submission?->assignment_id === $report->assignment_id)
            ->map(fn (OriginalityMatch $match): array => $this->pair($match))
            ->values()
            ->all();
    }

    /** @return array<string, mixed> */
    private function pair(OriginalityMatch $match): array
    {
        $evidence = (array) ($match->evidence ?? []);

        return [
            'version' => $match->against_submission_version_id,
            'score' => $match->score,
            'kind' => (string) ($evidence['kind'] ?? 'text'),
            'phrases' => array_values((array) ($evidence['phrases'] ?? [])),
            'sharedWords' => isset($evidence['shared_words']) ? (int) $evidence['shared_words'] : null,
        ];
    }

    /** @return list<array<string, mixed>> */
    private function files(array $findings): array
    {
        return collect($findings['files'] ?? [])->map(fn (array $file): array => [
            'name' => (string) ($file['name'] ?? ''),
            'bytes' => (int) ($file['bytes'] ?? 0),
            'mode' => (string) ($file['mode'] ?? 'unreadable'),
            'reading' => self::MODES[(string) ($file['mode'] ?? '')] ?? self::MODES['unreadable'],
        ])->values()->all();
    }

    /**
     * @param  array<string, mixed>  $findings
     * @param  list<array<string, mixed>>  $matches
     * @return array<string, mixed>
     */
    private function reading(OriginalityReport $report, array $findings, array $matches): string
    {
        if (! $report->state->scored()) {
            return $report->state === OriginalityState::Unsupported
                ? 'No similarity engine is available on this installation, so this hand-in was not compared.'
                : 'No similarity result has been recorded for this hand-in yet.';
        }

        $members = (int) ($findings['cohort']['members'] ?? 0);

        if ($report->score === null) {
            return $members === 0
                ? 'No other hand-in has been recorded for this assignment, so there was nothing to compare.'
                : 'No other hand-in in this assignment had wording this engine could compare.';
        }

        if ($matches === []) {
            return 'Nothing in this cohort matched this script closely enough for a marker to read.';
        }

        return 'Parts of this script match another hand-in in the same assignment. Read the wording before '
            .'you decide anything: a score is evidence for a marker, not a finding against a student.';
    }

    /** @return array<string, mixed> */
    private function unread(SubmissionVersion $version): array
    {
        return [
            'version' => $version->id,
            'state' => OriginalityState::Pending->value,
            'stateLabel' => OriginalityState::Pending->label(),
            'tone' => OriginalityState::Pending->tone(),
            'score' => null,
            'checkedAt' => null,
            'engine' => null,
            'coverage' => 'absent',
            'limitation' => null,
            'note' => null,
            'aiScreening' => 'not_offered',
            'files' => [],
            'cohort' => ['members' => 0, 'unmeasured' => 0, 'skipped' => 0],
            'matches' => [],
            'reading' => 'No similarity check has been recorded for this hand-in.',
        ];
    }
}
