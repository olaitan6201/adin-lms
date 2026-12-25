<?php

namespace Tests\Feature\Insights;

use App\Enums\EnrolmentStatus;
use Illuminate\Support\Facades\DB;

/**
 * The handles and reads the departmental fixture and its reconciliation share, so a test names a row by the
 * code the campus seeder gave it instead of carrying identifiers around.
 */
trait CampusHandles
{
    /** @return array<string, string> */
    private function campus(string $handle): string
    {
        return $this->departmentalCampus()[$handle];
    }

    private function demoUser(string $login): string
    {
        return (string) DB::table('users')->where('email', "$login@demo.example.test")->value('id');
    }

    private function offeringId(string $external): string
    {
        return (string) DB::table('offerings')->where('external_offering_id', $external)->value('id');
    }

    private function learnerId(string $external): string
    {
        return (string) DB::table('students')->where('external_student_id', $external)->value('id');
    }

    /** The account a learner signs in as, which is what the attendance marks are recorded against. */
    private function learnerUser(string $learner): string
    {
        return (string) DB::table('students')->where('id', $this->campus($learner))->value('user_id');
    }

    /** The name a desk prints for that learner, taken from the row rather than hard-coded. */
    private function learnerName(string $learner): string
    {
        return (string) DB::table('users')->where('id', $this->learnerUser($learner))->value('full_name');
    }

    /** The account that teaches this offering, which the lecturer report counts its marks and uploads against. */
    private function lecturerFor(string $handle): string
    {
        return in_array($handle, ['live', 'draft', 'archive'], true)
            ? $this->campus('user-eelect')
            : $this->campus('lecturer');
    }

    /** @return list<array{id: string, user: string, registered: bool}> every seat of the offering, learner code first */
    private function seats(string $offering): array
    {
        return DB::table('enrolments as e')->join('students as s', 's.id', '=', 'e.student_id')
            ->where('e.offering_id', $offering)->whereNotNull('s.user_id')->orderBy('s.external_student_id')
            ->get(['e.id', 's.user_id', 'e.status'])->map(fn ($row): array => [
                'id' => (string) $row->id,
                'user' => (string) $row->user_id,
                'registered' => (string) $row->status === EnrolmentStatus::Registered->value,
            ])->all();
    }
}
