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
        return DB::table('teaching_allocations')
            ->join('lecturers', 'lecturers.id', '=', 'teaching_allocations.lecturer_id')
            ->join('users', 'users.id', '=', 'lecturers.user_id')
            ->whereIn('teaching_allocations.offering_id', $ids)
            ->orderBy('users.full_name')
            ->get(['teaching_allocations.offering_id', 'lecturers.id as lecturer_id', 'users.full_name'])
            ->groupBy('offering_id')
            ->map(fn (Collection $group): Collection => $group
                ->map(fn (object $row): array => ['id' => (string) $row->lecturer_id, 'name' => (string) $row->full_name]));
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
