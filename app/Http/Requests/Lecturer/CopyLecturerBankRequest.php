<?php

namespace App\Http\Requests\Lecturer;

use App\Http\Requests\Assessment\CopyBankRequest;
use App\Services\Lecturer\LecturerCbtScope;

/**
 * The lecturer desk's copy of a same-course bank. What the copy may produce is
 * {@see CopyBankRequest}'s; what belongs to this door is that the lecturer teaches the source bank.
 */
final class CopyLecturerBankRequest extends CopyBankRequest
{
    public function authorize(LecturerCbtScope $scope): bool
    {
        $user = $this->user();

        if ($user?->lecturer === null) {
            return false;
        }

        $source = $this->foundSource();

        if ($source !== null) {
            abort_unless($scope->teachesBank($user, $source), 404);
        }

        return true;
    }
}
