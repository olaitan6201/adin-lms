<?php

namespace App\Services\Academics;

use App\Models\OfficialRegistration;
use App\Models\Student;
use Illuminate\Validation\ValidationException;

/**
 * The registration a number names, whichever way its rows arrived.
 */
final class PlacementIdentity
{
    /** The digest drawn from the institution's own code, which is what one registration is keyed on. */
    private const IDENTITY = 'registration_code:';

    /**
     * The record this number stands for, minted only when no record holds it yet.
     *
     * A code is the institution's name for one registration, so the identity is drawn from the code alone: a number
     * a registrar typed and the same number a source publishes arrive at one row, and the history a placement is
     * ordered by stays in one line rather than splitting across two registers that say the same thing about one
     * learner. A number the registers already hold under another learner is that registration rather than a new one,
     * so it is refused instead of re-pointed. A number held under more than one row — which the channel-namespaced
     * digests this application used to mint can leave behind — is answered by a person deciding which record the
     * history belongs to, because choosing here would rewrite a placement an officer accepted.
     *
     * @return string the registration this number names, which the caller writes its history under
     */
    public function resolve(PlacementCsvRow $row, Student $student): string
    {
        $held = OfficialRegistration::lockForUpdate()->where('registration_code', $row->registrationId)
            ->orderBy('id')->get(['id', 'student_id']);

        if ($held->count() > 1) {
            $this->hold('This registration number stands under '.$held->count().' records, which an officer has to reconcile first.');
        }

        $existing = $held->first();
        if ($existing !== null) {
            if ($existing->student_id !== $student->id) {
                $this->hold('This registration already belongs to a different student.');
            }

            return $existing->id;
        }

        return (string) OfficialRegistration::create([
            'registration_code' => $row->registrationId,
            'registration_key' => hash('sha256', self::IDENTITY.$row->registrationId),
            'student_id' => $student->id,
        ])->id;
    }

    private function hold(string $reason): never
    {
        throw ValidationException::withMessages(['placement' => $reason]);
    }
}
