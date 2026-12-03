<?php

namespace App\Services\Lecturer;

use App\Enums\Learning\ClassStatus;
use App\Enums\TeachingPlanStatus;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

final class LecturerCoursesPreparation
{
    private const RECORDING_LIMIT = 5;

    /**
     * @param  list<string>  $offeringIds
     * @param  array<string, string>  $codes
     * @return array{items: list<array<string, mixed>>, overflow: int}
     */
    public function build(array $offeringIds, array $codes): array
    {
        if ($offeringIds === []) {
            return ['items' => [], 'overflow' => 0];
        }

        $pending = $this->pendingRecordings($offeringIds);
        $items = $this->plans($offeringIds, $codes)
            ->concat($this->recordings($pending, $codes))
            ->values()
            ->all();

        return [
            'items' => $items,
            'overflow' => max(0, (int) (clone $pending)->count() - self::RECORDING_LIMIT),
        ];
    }

    /**
     * The highest revision of each offering's teaching plan, unapproved rows first.
     *
     * @param  list<string>  $offeringIds
     * @param  array<string, string>  $codes
     * @return Collection<int, array<string, mixed>>
     */
    private function plans(array $offeringIds, array $codes): Collection
    {
        return DB::table('teaching_plans as tp')
            ->whereIn('tp.offering_id', $offeringIds)
            ->whereNotExists(fn (Builder $later): Builder => $later
                ->from('teaching_plans as later_plans')
                ->whereColumn('later_plans.offering_id', 'tp.offering_id')
                ->whereColumn('later_plans.revision', '>', 'tp.revision'))
            ->get(['tp.id', 'tp.offering_id', 'tp.status'])
            ->sortBy(fn (object $plan): string => ($plan->status === TeachingPlanStatus::Approved->value ? '1' : '0')
                .'|'.($codes[$plan->offering_id] ?? ''))
            ->map(fn (object $plan): array => [
                'id' => $plan->id,
                'label' => ($codes[$plan->offering_id] ?? 'Course').' teaching plan',
                'state' => ['value' => (string) $plan->status, 'label' => $this->planLabel((string) $plan->status)],
                'tone' => $this->planTone((string) $plan->status),
            ]);
    }

    /** @param list<string> $offeringIds */
    private function pendingRecordings(array $offeringIds): Builder
    {
        return DB::table('classes as cl')
            ->whereIn('cl.offering_id', $offeringIds)
            ->where('cl.status', ClassStatus::Scheduled->value)
            ->whereNull('cl.recording_material_id')
            ->where('cl.ends_at', '<', now());
    }

    /**
     * @param  array<string, string>  $codes
     * @return Collection<int, array<string, mixed>>
     */
    private function recordings(Builder $pending, array $codes): Collection
    {
        return (clone $pending)
            ->orderByDesc('cl.ends_at')
            ->orderByDesc('cl.id')
            ->limit(self::RECORDING_LIMIT)
            ->get(['cl.id', 'cl.offering_id', 'cl.ends_at'])
            ->map(fn (object $class): array => [
                'id' => $class->id,
                'label' => ($codes[$class->offering_id] ?? 'Course').' · Recording '
                    .Carbon::parse($class->ends_at)->timezone(config('app.timezone'))->format('j M'),
                'state' => ['value' => 'pending', 'label' => 'Pending'],
                'tone' => 'amber',
            ]);
    }

    private function planLabel(string $status): string
    {
        return match ($status) {
            TeachingPlanStatus::Submitted->value => 'Submitted',
            TeachingPlanStatus::Approved->value => 'Approved',
            default => 'Rejected',
        };
    }

    private function planTone(string $status): string
    {
        return match ($status) {
            TeachingPlanStatus::Submitted->value => 'amber',
            TeachingPlanStatus::Approved->value => 'emerald',
            default => 'rose',
        };
    }
}
