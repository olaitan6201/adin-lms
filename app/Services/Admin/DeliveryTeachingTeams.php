<?php

namespace App\Services\Admin;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Who teaches each offering, read from the allocation rows. A lead whose allocation row is missing
 * is reported as no lead rather than as a ghost, so the drawer never preselects a name the desk
 * cannot save back.
 */
final class DeliveryTeachingTeams
{
    /**
     * @param  Collection<int, string>  $ids
     * @return Collection<string, Collection<int, array{id: string, name: string}>>
     */
    public function byOffering(Collection $ids): Collection
    {
        return $this->allocated($ids)
            ->groupBy('offering_id')
            ->map(fn (Collection $group): Collection => $group
                ->map(fn (object $row): array => ['id' => (string) $row->lecturer_id, 'name' => (string) $row->full_name]));
    }

    /**
     * The register column form of a team: the names only, with two lecturers who share a name shown
     * once. Ordered by the allocation row id after the name, so a tie in names cannot reorder the
     * list between two loads of the same data.
     *
     * @param  Collection<int, string>  $ids
     * @return array<string, list<string>>
     */
    public function names(Collection $ids): array
    {
        return $this->allocated($ids)
            ->groupBy('offering_id')
            ->map(fn (Collection $group): array => $group->pluck('full_name')->unique()->values()->all())
            ->all();
    }

    /**
     * The one presenter a desk shows for an offering: the first name of its team, so the calendar and
     * the classroom agree without either of them reading an offset out of the other's query.
     */
    public function name(string $offeringId): ?string
    {
        return $this->names(collect([$offeringId]))[$offeringId][0] ?? null;
    }

    /**
     * The single place the allocation, lecturer and account tables are joined for a set of offerings.
     * An empty set is answered without a round trip, which is what the desk pages want when a window
     * or a filtered register holds nothing.
     *
     * @param  Collection<int, string>  $ids
     * @return Collection<int, object{offering_id: string, lecturer_id: string, full_name: string}>
     */
    private function allocated(Collection $ids): Collection
    {
        if ($ids->isEmpty()) {
            return new Collection;
        }

        return DB::table('teaching_allocations')
            ->join('lecturers', 'lecturers.id', '=', 'teaching_allocations.lecturer_id')
            ->join('users', 'users.id', '=', 'lecturers.user_id')
            ->whereIn('teaching_allocations.offering_id', $ids)
            ->orderBy('users.full_name')
            ->orderBy('teaching_allocations.id')
            ->get(['teaching_allocations.offering_id', 'lecturers.id as lecturer_id', 'users.full_name']);
    }

    /**
     * The register column and the two drawer fields, taken from one offering's team.
     *
     * @param  list<array{id: string, name: string}>  $team
     * @return array{instructors: list<string>, lead: array{id: string, name: string}|null, assistants: list<array{id: string, name: string}>}
     */
    public function summary(array $team, ?string $leadId): array
    {
        return [
            'instructors' => array_column($team, 'name'),
            'lead' => current(array_filter($team, fn (array $member): bool => $member['id'] === $leadId)) ?: null,
            'assistants' => array_values(array_filter($team, fn (array $member): bool => $member['id'] !== $leadId)),
        ];
    }
}
