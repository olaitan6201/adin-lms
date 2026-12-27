<?php

namespace App\Services\Quality;

use App\Models\QualityCheckResult;
use App\Models\QualityFinding;
use App\Models\QualityRun;
use App\Models\User;
use Closure;
use Generator;
use RuntimeException;

/**
 * Streams the compliance report for the latest recorded run. The export is built from the
 * quality tables only: it carries rule text, evidence sentences and finding states, and has no
 * path to attempt responses, answer keys or unreleased grades.
 */
final class QualityReportCsv
{
    private const CHECK_COLUMNS = ['Course', 'Area', 'Rule', 'Evidence', 'Result'];

    private const FINDING_COLUMNS = ['Finding', 'Course', 'Owner', 'Age', 'State'];

    public function __construct(private readonly QualityAuditTrail $audit) {}

    public function stream(User $actor, QualityRun $run): Closure
    {
        $this->audit->export($actor, $run);

        return $this->write($run, $actor);
    }

    private function write(QualityRun $run, User $actor): Closure
    {
        return function () use ($run, $actor): void {
            $output = fopen('php://output', 'wb');

            if ($output === false) {
                throw new RuntimeException('Could not open the compliance report stream.');
            }

            try {
                foreach ($this->rows($run, $actor) as $row) {
                    if (fputcsv($output, $row, escape: '') === false) {
                        throw new RuntimeException('Could not write the compliance report.');
                    }
                }
            } finally {
                fclose($output);
            }
        };
    }

    /** @return Generator<int, list<string>> */
    private function rows(QualityRun $run, User $actor): Generator
    {
        yield ['Adin Open University — QA and compliance report'];
        yield ['Run', 'Scope', 'Recorded', 'Exported by'];
        yield [$this->text('run '.$run->sequence), $this->text($run->scope), $this->date($run->completed_at), $this->text($actor->full_name)];
        yield [];
        yield ['Checks run', (string) QualityCheckResult::where('run_id', $run->id)->count()];
        yield self::CHECK_COLUMNS;

        foreach (QualityCheckResult::where('run_id', $run->id)->orderBy('course_label')->orderBy('check_code')->cursor() as $result) {
            yield [
                $this->text($result->course_label),
                $this->text($result->area),
                $this->text($result->rule),
                $this->text($result->evidence),
                $this->text($result->state->label()),
            ];
        }

        yield from $this->findings();
    }

    /** @return Generator<int, list<string>> */
    private function findings(): Generator
    {
        $findings = QualityFinding::with('owner')->get()
            ->sort(fn (QualityFinding $first, QualityFinding $second): int => [
                $first->severity->weight(),
                $first->id,
            ] <=> [
                $second->severity->weight(),
                $second->id,
            ])
            ->values();
        yield [];
        yield ['Findings', (string) $findings->count()];
        yield self::FINDING_COLUMNS;

        foreach ($findings as $finding) {
            yield [
                $this->text($finding->title),
                $this->text($finding->course_label),
                $this->text($finding->owner?->full_name ?? 'Unassigned'),
                $this->date($finding->first_recorded_at),
                $this->text($finding->state->label()),
            ];
        }
    }

    private function date(?object $moment): string
    {
        return $moment === null ? 'Not recorded' : $moment->format('d M Y H:i');
    }

    /** Neutralise spreadsheet formula injection in any free-text column. */
    private function text(string $value): string
    {
        return preg_match('/\A(?:\s*[=+\-@]|[\t\r\n])/', $value) ? "'".$value : $value;
    }
}
