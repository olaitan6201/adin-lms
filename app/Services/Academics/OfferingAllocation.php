<?php

namespace App\Services\Academics;

use App\Enums\OfferingAuditAction;
use App\Enums\RoleCode;
use App\Enums\ScopeType;
use App\Models\AuditLog;
use App\Models\Lecturer;
use App\Models\Offering;
use App\Models\TeachingAllocation;
use App\Models\User;
use App\Services\Authority\ChangeRoleGrant;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * The teaching team of one offering: a single lead who answers for it and any number of assistants
 * who teach it with them. An allocation row is what opens the offering to a lecturer, so this writes
 * the same rows the staff directory writes and keeps each offering-scoped lecturer grant in lockstep
 * with them. A lecturer dropped here loses that grant; nobody else's access moves.
 */
final class OfferingAllocation
{
    public function __construct(private ChangeRoleGrant $grants) {}

    /**
     * @param  list<string>  $assistantIds
     */
    public function assign(Offering $offering, ?string $leadId, array $assistantIds, User $actor): void
    {
        DB::transaction(function () use ($offering, $leadId, $assistantIds, $actor): void {
            $team = $this->team($leadId, $assistantIds);
            $previousLead = $offering->lead_lecturer_id;
            $before = TeachingAllocation::where('offering_id', $offering->id)->pluck('lecturer_id')->all();
            $accounts = $this->accounts(array_unique([...$team, ...$before]));

            foreach (array_values(array_diff($before, $team)) as $lecturerId) {
                $this->remove($offering, $lecturerId, $accounts[$lecturerId], $actor);
            }

            // The whole team is re-applied, not only the arrivals: both writes are idempotent, so a
            // row recorded outside this desk cannot leave its lecturer without the offering grant.
            foreach ($team as $lecturerId) {
                $this->add($offering, $lecturerId, $accounts[$lecturerId], $actor);
            }

            $offering->forceFill(['lead_lecturer_id' => $leadId])->save();

            if ($team !== $before || $previousLead !== $leadId) {
                $this->audit($offering, $actor, $previousLead, $before, $leadId, $team);
            }
        });
    }

    /**
     * The lead teaches the offering as an allocation too, so the team is one de-duplicated set and
     * the register never counts the same lecturer twice.
     *
     * @param  list<string>  $assistantIds
     * @return list<string>
     */
    private function team(?string $leadId, array $assistantIds): array
    {
        $ids = array_values(array_unique(array_filter([...$assistantIds, $leadId])));
        sort($ids);

        return $ids;
    }

    /**
     * @param  list<string>  $lecturerIds
     * @return array<string, string>
     */
    private function accounts(array $lecturerIds): array
    {
        if ($lecturerIds === []) {
            return [];
        }

        $accounts = Lecturer::whereIn('id', $lecturerIds)->lockForUpdate()->pluck('user_id', 'id')->all();

        if (count($accounts) !== count($lecturerIds)) {
            throw ValidationException::withMessages([
                'lead_lecturer_id' => 'That lecturer is no longer on staff. Choose again.',
            ]);
        }

        return $accounts;
    }

    private function add(Offering $offering, string $lecturerId, string $userId, User $actor): void
    {
        TeachingAllocation::unguarded(fn () => TeachingAllocation::firstOrCreate([
            'offering_id' => $offering->id,
            'lecturer_id' => $lecturerId,
        ]));
        $this->grants->apply($userId, RoleCode::Lecturer, $this->scope($offering), false, $actor->id);
    }

    private function remove(Offering $offering, string $lecturerId, string $userId, User $actor): void
    {
        TeachingAllocation::where([
            'offering_id' => $offering->id,
            'lecturer_id' => $lecturerId,
        ])->delete();
        $this->grants->apply($userId, RoleCode::Lecturer, $this->scope($offering), true, $actor->id);
    }

    private function scope(Offering $offering): string
    {
        return ScopeType::Offering->key($offering->id);
    }

    /**
     * @param  list<string>  $before
     * @param  list<string>  $after
     */
    private function audit(
        Offering $offering,
        User $actor,
        ?string $previousLead,
        array $before,
        ?string $leadId,
        array $after,
    ): void {
        AuditLog::forceCreate([
            'actor_id' => $actor->id,
            'subject_key' => AuditLog::subject($offering),
            'action' => OfferingAuditAction::AllocationUpdated->value,
            'occurred_at' => now(),
            'details' => [
                'before' => ['lead' => $previousLead, 'team' => $before],
                'after' => ['lead' => $leadId, 'team' => $after],
            ],
        ]);
    }
}
