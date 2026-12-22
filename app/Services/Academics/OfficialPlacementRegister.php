<?php

namespace App\Services\Academics;

use App\Enums\PlacementUpdateDisposition;
use App\Models\AcademicPathway;
use App\Models\AcademicSession;
use App\Models\EntryCohort;
use App\Models\OfficialRegistration;
use App\Models\PlacementAcceptance;
use App\Models\PlacementUpdate;
use App\Models\ProgrammeLevel;
use App\Models\Student;
use App\Models\User;
use App\Services\Authority\ScopedAuthority;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use LogicException;

final class OfficialPlacementRegister
{
    public function __construct(
        private ScopedAuthority $authority,
        private PlacementPin $pins,
        private PlacementUpdateOrder $order,
        private PlacementIdentity $identity,
    ) {}

    /** @param list<PlacementCsvRow> $rows */
    public function upload(User $actor, array $rows): void
    {
        $this->authorize($actor);

        DB::transaction(function () use ($actor, $rows): void {
            foreach ($rows as $index => $row) {
                try {
                    $this->queue($actor, $row);
                } catch (ValidationException $error) {
                    $line = $index + 2;

                    throw ValidationException::withMessages(['file' => "Row $line: ".$error->getMessage()]);
                }
            }
        }, 3);
    }

    public function queue(User $actor, PlacementCsvRow $row): PlacementUpdate
    {
        $this->authorize($actor);

        if (! PlacementCsvRow::validUpdateNumber($row->updateNumber)) {
            $this->hold('The update number must be between 1 and 999999999.');
        }

        if (! $row->hasCalendarDate()) {
            $this->hold('Use a valid start date in YYYY-MM-DD format.');
        }

        return DB::transaction(function () use ($actor, $row): PlacementUpdate {
            $student = Student::where('external_student_id', $row->studentId)->lockForUpdate()->first();
            if ($student?->external_student_id !== $row->studentId
                || ! AcademicPathway::whereKey($row->pathwayId)->exists()
                || ! AcademicSession::whereKey($row->sessionId)->exists()
                || ! EntryCohort::whereKey($row->cohortId)->exists()
                || ! ProgrammeLevel::whereKey($row->programmeLevelId)->exists()) {
                $this->hold('Use a student and academic records already confirmed in the LMS.');
            }

            $registration = $this->identity->resolve($row, $student);

            $fields = [
                'academic_pathway_id' => $row->pathwayId,
                'academic_session_id' => $row->sessionId,
                'entry_cohort_id' => $row->cohortId,
                'programme_level_id' => $row->programmeLevelId,
                'effective_on' => $row->effectiveOn,
            ];
            $update = PlacementUpdate::lockForUpdate()->firstOrCreate(
                ['official_registration_id' => $registration, 'update_number' => $row->updateNumber],
                $fields + ['submitted_by' => $actor->id],
            );
            if (! $this->carries($update, $row)) {
                $this->hold('This update number already has different details.');
            }

            return $update;
        }, 3);
    }

    /**
     * Hand one source's snapshot to the queue under the number this register's own history gives it. A registrar
     * typing a CSV decides a row's number; a source stating only its standing cannot, and the counter a publisher
     * stamps is that channel's clock rather than this register's sequence. So a snapshot arrives numberless and
     * takes the place after the last row the registration holds, under the same locks the typed path takes. One
     * already held at that place queues nothing, so replaying an unchanged export leaves no duplicate to read;
     * a snapshot that moved queues the move as the row an officer reviews. Accepted history is never reached.
     */
    public function queueNext(User $actor, PlacementCsvRow $snapshot): ?PlacementUpdate
    {
        if ($snapshot->updateNumber !== PlacementCsvRow::ALLOCATED) {
            throw new LogicException('A snapshot handed for its place in the sequence carries no number of its own.');
        }

        return DB::transaction(function () use ($actor, $snapshot): ?PlacementUpdate {
            if ($this->current($snapshot)) {
                return null;
            }

            $held = $this->reviewed($snapshot);

            return $this->queue($actor, $snapshot->numbered(($held->update_number ?? 0) + 1));
        }, 3);
    }

    /** Whether this register already ends on this standing for this learner, not merely under a matching number. */
    public function current(PlacementCsvRow $snapshot): bool
    {
        $held = $this->reviewed($snapshot);

        return $held !== null && $this->carries($held, $snapshot);
    }

    /**
     * The review item a registration's history ends on, or nothing while it holds none. Read without a lock so
     * a report can say what a handover would do; {@see self::queueNext()} weighs the same answer again under one.
     * A split registration answers nothing: an officer settles it before any row can be reviewed.
     */
    private function reviewed(PlacementCsvRow $snapshot): ?PlacementUpdate
    {
        $codes = OfficialRegistration::where('registration_code', $snapshot->registrationId)->pluck('id');

        return $codes->count() === 1
            ? PlacementUpdate::where('official_registration_id', $codes->first())->orderByDesc('update_number')->first()
            : null;
    }

    /** Whether one review row holds the standing a source states: its tuple part for part, and its learner. */
    private function carries(PlacementUpdate $update, PlacementCsvRow $row): bool
    {
        if ($update->academic_pathway_id !== $row->pathwayId
            || $update->academic_session_id !== $row->sessionId
            || $update->entry_cohort_id !== $row->cohortId
            || $update->programme_level_id !== $row->programmeLevelId
            || $update->effective_on->toDateString() !== $row->effectiveOn) {
            return false;
        }

        $owner = OfficialRegistration::whereKey($update->official_registration_id)->value('student_id');

        return $owner !== null && Student::whereKey($owner)->where('external_student_id', $row->studentId)->exists();
    }

    public function accept(User $actor, PlacementUpdate $update, ?string $note = null): PlacementAcceptance
    {
        $this->authorize($actor);
        $owner = OfficialRegistration::findOrFail($update->official_registration_id);

        return DB::transaction(function () use ($actor, $update, $note, $owner): PlacementAcceptance {
            Student::lockForUpdate()->findOrFail($owner->student_id);
            $registration = OfficialRegistration::lockForUpdate()->findOrFail($update->official_registration_id);
            $row = PlacementUpdate::where('official_registration_id', $registration->id)->lockForUpdate()->findOrFail($update->id);
            if ($existing = $row->acceptance()->lockForUpdate()->first()) {
                return $existing;
            }

            $previous = PlacementUpdate::where('placement_updates.official_registration_id', $registration->id)
                ->join('placement_acceptances as accepted', 'accepted.placement_update_id', '=', 'placement_updates.id')
                ->orderByDesc('placement_updates.update_number')->lockForUpdate()
                ->first(['placement_updates.*']);

            if ($this->order->next($row->update_number, $previous?->update_number ?? 0) !== PlacementUpdateDisposition::ReadyForReview) {
                $this->hold('Review the missing earlier update first.');
            }

            [$pin, $approvedAt, $effectiveAt] = $this->pins->resolve($row, $previous, $note);

            return $row->acceptance()->create([
                'curriculum_adoption_decision_id' => $pin->id,
                'approved_by' => $actor->id,
                'approved_at' => $approvedAt,
                'effective_at' => $effectiveAt,
                'approval_note' => $note,
            ]);
        }, 3);
    }

    private function authorize(User $actor): void
    {
        if (! $this->authority->registrarAllows($actor)) {
            throw new AuthorizationException;
        }
    }

    private function hold(string $reason): never
    {
        throw ValidationException::withMessages(['placement' => $reason]);
    }
}
