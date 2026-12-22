<?php

namespace Tests\Feature;

use App\Models\CurriculumAdoption;
use App\Models\OfficialRegistration;
use App\Models\PlacementUpdate;
use App\Models\ProgrammeLevel;
use App\Models\Student;
use App\Services\Academics\OfficialPlacementRegister;
use App\Services\Academics\PlacementCsvRow;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\Support\AcademicAccess;
use Tests\TestCase;

/**
 * One registration number standing for one registration, whichever way its rows arrived.
 *
 * The registers used to digest the channel into the identity, so the number a registrar typed and the same number
 * another route carried could land two rows that each hold part of one learner's history — and the sequence a
 * placement is reviewed by only orders the rows under one of them. These cases hold the register to the code: reuse
 * the record a number already names, refuse a number that belongs to someone else, and leave a split number for a
 * person to reconcile rather than pick a winner.
 */
final class OfficialPlacementIdentityTest extends TestCase
{
    use AcademicAccess, RefreshDatabase;

    public function test_a_number_already_held_under_another_digest_is_used_rather_than_minted_again(): void
    {
        $actor = $this->academicUser('registrar');
        $row = $this->row();
        $seeded = $this->hold($row->studentId, $row->registrationId, hash('sha256', 'prototype:'.$row->studentId));

        $update = app(OfficialPlacementRegister::class)->queue($actor, $this->revision($row, 2));

        $this->assertSame(1, OfficialRegistration::count());
        $this->assertSame($seeded->id, $update->official_registration_id);
    }

    public function test_two_updates_of_one_number_hang_off_the_single_record_it_names(): void
    {
        $actor = $this->academicUser('registrar');
        $row = $this->row();
        $register = app(OfficialPlacementRegister::class);

        $first = $register->queue($actor, $row);
        $second = $register->queue($actor, $this->revision($row, 2));

        $this->assertSame(1, OfficialRegistration::count());
        $this->assertSame($first->official_registration_id, $second->official_registration_id);
        $this->assertSame([1, 2], PlacementUpdate::where('official_registration_id', $second->official_registration_id)
            ->orderBy('update_number')->pluck('update_number')->all());
    }

    public function test_a_number_that_belongs_to_another_learner_is_refused_rather_than_repointed(): void
    {
        $actor = $this->academicUser('registrar');
        $row = $this->row();
        app(OfficialPlacementRegister::class)->queue($actor, $row);
        $other = $this->revision(new PlacementCsvRow(
            $row->registrationId, 1, Student::factory()->create()->external_student_id, $row->pathwayId,
            $row->sessionId, $row->cohortId, $row->programmeLevelId, $row->effectiveOn,
        ), 1);

        $this->assertHeld(fn () => app(OfficialPlacementRegister::class)->queue($actor, $other), 'belongs to a different student');
        $this->assertSame(1, OfficialRegistration::count());
        $this->assertSame(1, PlacementUpdate::count());
    }

    public function test_a_number_split_across_two_records_waits_for_an_officer_to_reconcile_them(): void
    {
        $actor = $this->academicUser('registrar');
        $row = $this->row();
        $this->hold($row->studentId, $row->registrationId, hash('sha256', 'registrar_csv:'.$row->registrationId));
        $this->hold($row->studentId, $row->registrationId, hash('sha256', 'prototype:'.$row->studentId));

        $this->assertHeld(fn () => app(OfficialPlacementRegister::class)->queue($actor, $row), 'which an officer has to reconcile first');
        $this->assertSame(2, OfficialRegistration::count());
        $this->assertDatabaseEmpty('placement_updates');
    }

    /** A registration the registers already hold, keyed the way the channel that minted it keyed it. */
    private function hold(string $learner, string $code, string $key): OfficialRegistration
    {
        return OfficialRegistration::create([
            'registration_code' => $code,
            'registration_key' => $key,
            'student_id' => Student::where('external_student_id', $learner)->value('id'),
        ]);
    }

    private function row(): PlacementCsvRow
    {
        $adoption = CurriculumAdoption::factory()->create();
        $student = Student::factory()->create();
        $level = ProgrammeLevel::factory()->for($adoption->activeDecision->academicPathway->programme, 'programme')->create();

        return new PlacementCsvRow(
            'REG-001', 1, $student->external_student_id, $adoption->academic_pathway_id,
            $adoption->academic_session_id, $adoption->entry_cohort_id, $level->id,
            now()->startOfYear()->toDateString(),
        );
    }

    private function revision(PlacementCsvRow $row, int $number): PlacementCsvRow
    {
        return new PlacementCsvRow(
            $row->registrationId, $number, $row->studentId, $row->pathwayId,
            $row->sessionId, $row->cohortId, $row->programmeLevelId, $row->effectiveOn,
        );
    }

    private function assertHeld(callable $operation, string $reason): void
    {
        try {
            $operation();
            $this->fail('The registration should have stayed on hold.');
        } catch (ValidationException $exception) {
            $this->assertStringContainsString($reason, $exception->errors()['placement'][0]);
        }
    }
}
