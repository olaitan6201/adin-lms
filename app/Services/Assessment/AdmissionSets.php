<?php

namespace App\Services\Assessment;

use App\Enums\EnrolmentStatus;
use App\Models\AcademicSession;
use App\Models\Enrolment;
use App\Models\EntryCohort;
use App\Models\Offering;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Resolves a learner's admission set from the accepted official placement the platform applied to
 * their enrolment. A recorded enrolment context pin wins; otherwise the highest accepted update
 * number is current, which is the platform's ordering, so a backdated correction still supersedes
 * the update it replaced. The placement names both the entry cohort and the academic session the
 * learner was admitted into; the session is the set whose scale their gradebook pins.
 */
final class AdmissionSets
{
    /**
     * @param  Collection<int, Enrolment>  $enrolments
     * @return array<string, EntryCohort> Keyed by enrolment ID.
     */
    public function forEnrolments(Collection $enrolments): array
    {
        return array_map(
            fn (array $resolved): EntryCohort => $resolved['cohort'],
            $this->resolved($enrolments),
        );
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
     *     sessions: array<string, AcademicSession>,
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

        $resolved = $this->resolved($enrolments);
        $byEnrolment = $enrolments->mapWithKeys(
            fn (Enrolment $enrolment): array => [$enrolment->id => $resolved[$enrolment->id]['cohort'] ?? null],
        );

        $sessions = [];
        foreach ($resolved as $row) {
            if ($row['session'] !== null) {
                $sessions[$row['cohort']->id] ??= $row['session'];
            }
        }

        return [
            'enrolments' => $enrolments,
            'byEnrolment' => $byEnrolment,
            'sets' => $byEnrolment->filter()->unique('id')->sortBy('code')->values(),
            'sessions' => $sessions,
            'unplaced' => $byEnrolment->filter(fn (?EntryCohort $set): bool => $set === null)->count(),
        ];
    }

    /**
     * @param  Collection<int, Enrolment>  $enrolments
     * @return array<string, array{cohort: EntryCohort, session: ?AcademicSession}>
     */
    private function resolved(Collection $enrolments): array
    {
        if ($enrolments->isEmpty()) {
            return [];
        }

        $pinned = $this->pinned($enrolments->pluck('id')->all());
        $placed = $this->placed($enrolments->pluck('student_id')->unique()->values()->all());

        $picks = [];
        foreach ($enrolments as $enrolment) {
            $pick = $pinned[$enrolment->id] ?? $placed[$enrolment->student_id] ?? null;
            if ($pick !== null && $pick['cohort'] !== null) {
                $picks[$enrolment->id] = $pick;
            }
        }

        $cohorts = EntryCohort::query()
            ->whereIn('id', collect($picks)->pluck('cohort')->unique()->values()->all())
            ->get()
            ->keyBy('id');
        $sessions = AcademicSession::query()
            ->whereIn('id', collect($picks)->pluck('session')->filter()->unique()->values()->all())
            ->get()
            ->keyBy('id');

        $resolved = [];
        foreach ($picks as $enrolmentId => $pick) {
            $cohort = $cohorts->get($pick['cohort']);
            if ($cohort !== null) {
                $resolved[$enrolmentId] = ['cohort' => $cohort, 'session' => $sessions->get($pick['session'] ?? '')];
            }
        }

        return $resolved;
    }

    /**
     * The placement the platform recorded for an enrolment when it linked the roster.
     *
     * @param  list<string>  $enrolmentIds
     * @return array<string, array{cohort: ?string, session: ?string}>
     */
    private function pinned(array $enrolmentIds): array
    {
        $rows = DB::table('enrolment_academic_contexts')
            ->join('placement_acceptances', 'placement_acceptances.id', '=', 'enrolment_academic_contexts.placement_acceptance_id')
            ->join('placement_updates', 'placement_updates.id', '=', 'placement_acceptances.placement_update_id')
            ->whereIn('enrolment_academic_contexts.enrolment_id', $enrolmentIds)
            ->get([
                'enrolment_academic_contexts.enrolment_id',
                'placement_updates.entry_cohort_id',
                'placement_updates.academic_session_id',
            ]);

        $picks = [];
        foreach ($rows as $row) {
            $picks[$row->enrolment_id] = ['cohort' => $row->entry_cohort_id, 'session' => $row->academic_session_id];
        }

        return $picks;
    }

    /**
     * @param  list<string>  $studentIds
     * @return array<string, array{cohort: ?string, session: ?string}>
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
            ->get([
                'official_registrations.student_id',
                'placement_updates.entry_cohort_id',
                'placement_updates.academic_session_id',
            ]);

        $picks = [];
        foreach ($rows as $row) {
            if (isset($picks[$row->student_id])) {
                continue;
            }

            $picks[$row->student_id] = ['cohort' => $row->entry_cohort_id, 'session' => $row->academic_session_id];
        }

        return $picks;
    }
}
