<?php

namespace Tests\Support;

use App\Models\CurriculumAdoptionDecision;
use App\Models\Enrolment;
use App\Models\EntryCohort;
use App\Models\OfficialRegistration;
use App\Models\PlacementAcceptance;
use App\Models\PlacementUpdate;
use App\Models\ProgrammeLevel;
use App\Models\User;

trait BuildsAdmissionSets
{
    protected function admissionSet(string $code, string $label): EntryCohort
    {
        return EntryCohort::factory()->create(['code' => $code, 'label' => $label]);
    }

    protected function placeInSet(Enrolment $enrolment, EntryCohort $set, User $actor, int $number = 1, ?string $effectiveOn = null): PlacementUpdate
    {
        $decision = CurriculumAdoptionDecision::factory()->create([
            'entry_cohort_id' => $set->id,
            'approved_by' => $actor->id,
        ]);
        $registration = OfficialRegistration::firstOrCreate(
            ['student_id' => $enrolment->student_id],
            [
                'registration_code' => 'REG-'.$enrolment->student_id,
                'registration_key' => hash('sha256', 'test:'.$enrolment->student_id),
            ],
        );
        $level = ProgrammeLevel::factory()->for($decision->academicPathway->programme, 'programme')->create();
        $update = PlacementUpdate::firstOrCreate(
            ['official_registration_id' => $registration->id, 'update_number' => $number],
            [
                'academic_pathway_id' => $decision->academic_pathway_id,
                'academic_session_id' => $decision->academic_session_id,
                'entry_cohort_id' => $set->id,
                'programme_level_id' => $level->id,
                'effective_on' => $effectiveOn ?? $decision->academicSession->starts_on->toDateString(),
                'submitted_by' => $actor->id,
            ],
        );
        if ($update->acceptance()->doesntExist()) {
            PlacementAcceptance::forceCreate([
                'placement_update_id' => $update->id,
                'curriculum_adoption_decision_id' => $decision->id,
                'approved_by' => $actor->id,
                'approved_at' => now(),
                'effective_at' => now(),
                'approval_note' => 'Placed for assessment setup.',
            ]);
        }

        return $update;
    }
}
