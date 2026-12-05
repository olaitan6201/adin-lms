<?php

namespace App\Services\Assessment;

use App\Enums\EnrolmentStatus;
use App\Models\Enrolment;
use App\Models\EntryCohort;
use App\Models\Offering;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Resolves a learner's admission set from the accepted official placement the platform applied to
 * their enrolment. A recorded enrolment context pin wins; otherwise the highest accepted update
 * number is current, which is the platform's ordering, so a backdated correction still supersedes
 * the update it replaced. A learner without an accepted placement has no set and cannot be graded
 * against a set scale.
 */
final class AdmissionSets
{
    /**
     * @param  Collection<int, Enrolment>  $enrolments
     * @return array<string, EntryCohort> Keyed by enrolment ID.
     */
    public function forEnrolments(Collection $enrolments): array
    {
        if ($enrolments->isEmpty()) {
            return [];
        }

        $pinned = $this->pinned($enrolments->pluck('id')->all());
        $placed = $this->placed($enrolments->pluck('student_id')->unique()->values()->all());
        $cohorts = EntryCohort::query()
            ->whereIn('id', collect([...$pinned, ...$placed])->filter()->unique()->values()->all())
            ->get()
            ->keyBy('id');

        $sets = [];
        foreach ($enrolments as $enrolment) {
            $cohort = $cohorts->get($pinned[$enrolment->id] ?? $placed[$enrolment->student_id] ?? '');
            if ($cohort !== null) {
                $sets[$enrolment->id] = $cohort;
            }
        }

        return $sets;
    }

    public function forEnrolment(Enrolment $enrolment): ?EntryCohort
    {
        return $this->forEnrolments(collect([$enrolment]))[$enrolment->id] ?? null;
    }

    /**
     * @return array{
     *     enrolments: Collection<int, Enrolment>,
     *     byEnrolment: Collection<string, ?EntryCohort>,
     *     sets: Collection<int, EntryCohort>,
     *     unplaced: int
     * }
     */
    public function forOffering(Offering $offering): array
    {
        $enrolments = Enrolment::query()
            ->where('offering_id', $offering->id)
            ->where('status', EnrolmentStatus::Registered->value)
            ->orderBy('id')
            ->get(['id', 'student_id']);

        $sets = $this->forEnrolments($enrolments);
        $byEnrolment = $enrolments->mapWithKeys(
            fn (Enrolment $enrolment): array => [$enrolment->id => $sets[$enrolment->id] ?? null],
        );

        return [
            'enrolments' => $enrolments,
            'byEnrolment' => $byEnrolment,
            'sets' => $byEnrolment->filter()->unique('id')->sortBy('code')->values(),
            'unplaced' => $byEnrolment->filter(fn (?EntryCohort $set): bool => $set === null)->count(),
        ];
    }

    /**
     * The placement the platform recorded for an enrolment when it linked the roster.
     *
     * @param  list<string>  $enrolmentIds
     * @return array<string, string> Enrolment ID to entry cohort ID.
     */
    private function pinned(array $enrolmentIds): array
    {
        return DB::table('enrolment_academic_contexts')
            ->join('placement_acceptances', 'placement_acceptances.id', '=', 'enrolment_academic_contexts.placement_acceptance_id')
            ->join('placement_updates', 'placement_updates.id', '=', 'placement_acceptances.placement_update_id')
            ->whereIn('enrolment_academic_contexts.enrolment_id', $enrolmentIds)
            ->pluck('placement_updates.entry_cohort_id', 'enrolment_academic_contexts.enrolment_id')
            ->all();
    }

    /**
     * @param  list<string>  $studentIds
     * @return array<string, string> Student ID to entry cohort ID.
     */
    private function placed(array $studentIds): array
    {
        $rows = DB::table('placement_updates')
            ->join('official_registrations', 'official_registrations.id', '=', 'placement_updates.official_registration_id')
            ->join('placement_acceptances', 'placement_acceptances.placement_update_id', '=', 'placement_updates.id')
            ->whereIn('official_registrations.student_id', $studentIds)
            ->orderBy('official_registrations.student_id')
            ->orderByDesc('placement_updates.update_number')
            ->orderByDesc('placement_updates.effective_on')
            ->orderByDesc('placement_updates.id')
            ->get(['official_registrations.student_id', 'placement_updates.entry_cohort_id']);

        $sets = [];
        foreach ($rows as $row) {
            if ($row->entry_cohort_id === null || isset($sets[$row->student_id])) {
                continue;
            }

            $sets[$row->student_id] = $row->entry_cohort_id;
        }

        return $sets;
    }
}
