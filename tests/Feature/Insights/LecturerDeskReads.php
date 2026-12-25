<?php

namespace Tests\Feature\Insights;

use App\Enums\Assessment\ModerationStatus;
use App\Enums\EnrolmentStatus;
use App\Enums\Learning\ClassStatus;
use App\Enums\OfferingStatus;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * The lecturer desk's four counts, written against the tables: what is filed and unmarked, which classes are on
 * this week's calendar and which ended with nothing recorded, which results were released, and how many seats
 * are registered. Each read is the row set the card that shares its name is supposed to hold.
 *
 * No class under test is named here — the released-result gate in particular is restated from the columns
 * rather than calling the service that enforces it, so a card and its drill-down agreeing proves nothing unless
 * both agree with these rows.
 */
trait LecturerDeskReads
{
    /** @param list<string> $ids @return array{awaiting: int, new: int, ids: list<string>} */
    private function deskQueue(array $ids): array
    {
        if ($ids === []) {
            return ['awaiting' => 0, 'new' => 0, 'ids' => []];
        }

        $open = fn (): Builder => DB::table('submissions as sub')
            ->join('assignments as a', 'a.id', '=', 'sub.assignment_id')
            ->join('assessment_items as i', 'i.id', '=', 'a.item_id')
            ->join('gradebooks as g', 'g.id', '=', 'i.gradebook_id')
            ->join('submission_versions as v', 'v.submission_id', '=', 'sub.id')
            ->whereIn('g.offering_id', $ids)
            ->whereNotExists(fn (Builder $later): Builder => $later->from('submission_versions as newer')
                ->whereColumn('newer.submission_id', 'sub.id')->whereColumn('newer.revision', '>', 'v.revision'))
            ->whereNotExists(fn (Builder $scored): Builder => $scored->from('assessment_scores as sc')
                ->whereColumn('sc.submission_version_id', 'v.id'));

        return [
            'awaiting' => (int) $open()->count(),
            'new' => (int) $open()->where('v.submitted_at', '>=', now()->subDay())->count(),
            'ids' => $open()->orderBy('v.submitted_at')->orderBy('v.id')->limit(12)->pluck('v.id')->all(),
        ];
    }

    /** @param list<string> $ids @return array{live: int, recordings: int} */
    private function deskClassTally(array $ids): array
    {
        $recorded = $this->deskRecordings($ids);

        return [
            'live' => count($this->deskWeekClasses($ids)),
            'recordings' => count($recorded),
        ];
    }

    /** @param list<string> $ids @return list<string> the class ids still on this week's calendar */
    private function deskWeekClasses(array $ids): array
    {
        if ($ids === []) {
            return [];
        }

        return DB::table('classes')->whereIn('offering_id', $ids)
            ->where('status', ClassStatus::Scheduled->value)
            ->whereBetween('starts_at', [now()->startOfWeek(), now()->endOfWeek()])
            ->pluck('id')->all();
    }

    /**
     * A class the calendar still carries whose hour has passed with no recording saved against it — the
     * publish the figure on the classes card owes.
     *
     * @param  list<string>  $ids  @return list<array{id: string, offering: string}>
     */
    private function deskRecordings(array $ids): array
    {
        if ($ids === []) {
            return [];
        }

        return DB::table('classes')->whereIn('offering_id', $ids)
            ->where('status', ClassStatus::Scheduled->value)->whereNull('recording_material_id')
            ->where('ends_at', '<', now())->orderBy('starts_at')->orderBy('id')
            ->get(['id', 'offering_id'])->map(fn (object $row): array => [
                'id' => (string) $row->id, 'offering' => (string) $row->offering_id,
            ])->all();
    }

    /**
     * The latest released result of each registered seat of these offerings: approved, moderated, published
     * before this instant, with no later released revision behind it.
     *
     * @param  list<string>  $ids
     * @return Collection<int, object{published_at: string, value: float}>
     */
    private function deskReleased(array $ids): Collection
    {
        if ($ids === []) {
            return collect();
        }

        $released = fn (Builder $query, string $alias): Builder => $query
            ->whereNotNull($alias.'.approved_at')->whereNotNull($alias.'.approved_by')
            ->where($alias.'.moderation_status', ModerationStatus::Approved->value)
            ->where($alias.'.published_at', '<=', now());

        return $released(DB::table('grades as g')
            ->join('enrolments as e', 'e.id', '=', 'g.enrolment_id')
            ->whereIn('e.offering_id', $ids)->where('e.status', EnrolmentStatus::Registered->value), 'g')
            ->whereNotExists(fn (Builder $later): Builder => $released(
                $later->selectRaw('1')->from('grades as lg')
                    ->whereColumn('lg.enrolment_id', 'g.enrolment_id')->whereColumn('lg.revision', '>', 'g.revision'),
                'lg',
            ))
            ->orderBy('g.published_at')->get(['g.published_at', 'g.total_percent'])
            ->map(fn (object $row): object => (object) [
                'published_at' => (string) $row->published_at, 'value' => (float) $row->total_percent,
            ]);
    }

    /** @return array<string, object{registered: int, finished: int}> seats and finishes, keyed by offering */
    private function deskSeatTotals(array $ids): array
    {
        if ($ids === []) {
            return [];
        }

        return DB::table('enrolments')->whereIn('offering_id', $ids)
            ->where('status', EnrolmentStatus::Registered->value)
            ->selectRaw('offering_id, count(*) as registered, count(case when completed_at is not null then 1 end) as finished')
            ->groupBy('offering_id')->get()->keyBy('offering_id')->all();
    }

    /** @param Collection<int, object> $released @return ?array{values: list<float>, label: string} */
    private function deskSpark(Collection $released): ?array
    {
        $weeks = [];

        foreach ($released as $result) {
            $week = Carbon::parse($result->published_at)->timezone(config('app.timezone'))
                ->startOfWeek(Carbon::MONDAY)->toDateString();
            $weeks[$week][] = $result->value;
        }

        if (count($weeks) < 2) {
            return null;
        }

        $means = array_map(fn (array $scores): float => (float) number_format(array_sum($scores) / count($scores), 2), $weeks);

        return ['values' => array_slice(array_values($means), -6), 'label' => 'Weekly mean score'];
    }

    private function deskState(OfferingStatus $status): string
    {
        return match ($status) {
            OfferingStatus::Draft => 'Draft',
            OfferingStatus::Published => 'Published',
            OfferingStatus::Unpublished => 'Unpublished',
            OfferingStatus::Archived => 'Archived',
        };
    }

    private function deskMode(string $mode): ?string
    {
        return match ($mode) {
            'online' => 'Online',
            'blended' => 'Blended',
            'face_to_face' => 'Face to face',
            default => null,
        };
    }
}
