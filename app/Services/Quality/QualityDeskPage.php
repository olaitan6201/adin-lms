<?php

namespace App\Services\Quality;

use App\Enums\QualityCheckState;
use App\Models\QualityCheckResult;
use App\Models\QualityFinding;
use App\Models\QualityRun;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;

/**
 * Reads the compliance desk back out of persisted runs. Nothing is computed at render time
 * that a run did not already prove and store.
 */
final class QualityDeskPage
{
    private const DISPLAY_CHECKS = 10;

    private const DISPLAY_FINDINGS = 10;

    public function __construct(private readonly QualityReviewQueue $queue) {}

    /** @return array<string, mixed> */
    public function read(?QualityRun $run, User $actor): array
    {
        return [
            'run' => $run,
            'summary' => $this->summary($run),
            'checks' => $this->checks($run),
            'findings' => $this->findings($actor),
            'queue' => $this->queue->rows($actor),
        ];
    }

    /** @return array<string, mixed> */
    private function summary(?QualityRun $run): array
    {
        $counts = $run === null ? [] : $this->states($run->id);
        $passed = $counts[QualityCheckState::Pass->value] ?? 0;
        $total = array_sum($counts);

        return [
            'scope' => $run?->scope ?? 'No compliance run recorded yet',
            'lastRun' => $run?->completed_at === null ? 'Never' : $this->stamp($run->completed_at),
            'coursesInScope' => $run === null ? 0 : (int) QualityCheckResult::where('run_id', $run->id)->distinct()->count('course_label'),
            'checksRun' => $total,
            'passed' => $passed,
            'watch' => $counts[QualityCheckState::Watch->value] ?? 0,
            'failed' => $counts[QualityCheckState::Fail->value] ?? 0,
            'percent' => $total === 0 ? 0 : (int) round(($passed / $total) * 100),
        ];
    }

    /** @return array<string, int> */
    private function states(string $runId): array
    {
        return DB::table('quality_check_results')->where('run_id', $runId)
            ->groupBy('state')->selectRaw('state, count(*) as aggregate')->pluck('aggregate', 'state')
            ->mapWithKeys(fn ($total, string $state): array => [$state => (int) $total])->all();
    }

    /** @return list<array<string, mixed>> */
    private function checks(?QualityRun $run): array
    {
        if ($run === null) {
            return [];
        }

        return $this->ordered(QualityCheckResult::where('run_id', $run->id)
            ->orderBy('course_label')->orderBy('check_code')->get())
            ->take(self::DISPLAY_CHECKS)
            ->map(fn (QualityCheckResult $result): array => [
                'id' => $result->id,
                'course' => $result->course_label,
                'area' => $result->area,
                'rule' => $result->rule,
                'evidence' => $result->evidence,
                'state' => $result->state->value,
                'result' => $result->state->label(),
                'tone' => $result->state->tone(),
            ])->all();
    }

    /** @return list<array<string, mixed>> */
    private function findings(User $actor): array
    {
        return $this->findingQuery()->map(fn (QualityFinding $finding): array => [
            'id' => $finding->id,
            'title' => $finding->title,
            'course' => $finding->course_label,
            'owner' => $finding->owner?->full_name ?? 'Unassigned',
            'age' => $this->age($finding->first_recorded_at),
            'state' => $finding->state->value,
            'label' => $finding->state->label(),
            'tone' => $finding->state->tone(),
            'severity' => $finding->severity->value,
            'dot' => $finding->severity->dot(),
            'decision' => $finding->state->actionLabel(),
            'href' => $this->decisionHref($actor, $finding),
        ])->all();
    }

    /**
     * Open and acknowledged findings are reviewed before closed ones, and severity breaks the tie
     * inside a state. A reviewer sees a decision control only where the policy grants one.
     *
     * @return Collection<int, QualityFinding>
     */
    private function findingQuery(): Collection
    {
        return QualityFinding::with('owner')->get()
            ->sortBy([
                fn (QualityFinding $finding): int => $finding->state->weight(),
                fn (QualityFinding $finding): int => $finding->severity->weight(),
                fn (QualityFinding $finding): string => $finding->id,
            ])->take(self::DISPLAY_FINDINGS)->values();
    }

    private function decisionHref(User $actor, QualityFinding $finding): ?string
    {
        if (! Route::has('quality.finding.decide') || ! $actor->can('advance', $finding)) {
            return null;
        }

        return route('quality.finding.decide', $finding->id, false);
    }

    /** @param Collection<int, QualityCheckResult> $results */
    private function ordered(Collection $results): Collection
    {
        return $results->sortBy([
            fn (QualityCheckResult $result): int => $result->state->weight(),
            fn (QualityCheckResult $result): string => $result->course_label.$result->check_code->value,
        ])->values();
    }

    private function age(?CarbonInterface $since): string
    {
        return $since === null ? 'Not recorded' : str_replace(' ago', '', $since->diffForHumans(['short' => true, 'parts' => 1]));
    }

    private function stamp(?CarbonInterface $moment): string
    {
        return $moment === null ? 'Never' : $moment->format('d M Y, H:i');
    }
}
