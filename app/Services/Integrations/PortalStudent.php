<?php

namespace App\Services\Integrations;

use App\Enums\AccountStatus;
use App\Enums\RoleCode;
use App\Enums\StudentStatus;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;

final class PortalStudent
{
    public function resolve(string $issuer, string $subject): User
    {
        $mapping = $this->mapping($issuer, $subject);
        $user = $this->withoutOtherRoles()
            ->whereKey($mapping['user_id'])
            ->where('status', AccountStatus::Active)
            ->with('student:id,user_id,external_student_id,status')
            ->first();

        abort_unless($user && $user->getKey() === $mapping['user_id'], 403);
        $student = $user->student;
        abort_unless($student && $student->status === StudentStatus::Active
            && $student->user_id === $mapping['user_id']
            && $student->external_student_id === $mapping['student_code'], 403);

        return $user->unsetRelation('student');
    }

    public function isStudentOnly(User $user): bool
    {
        return $this->withoutOtherRoles()->whereKey($user->getKey())->has('student')->exists();
    }

    /** @return Builder<User> */
    private function withoutOtherRoles(): Builder
    {
        return User::query()
            ->doesntHave('lecturer')
            ->whereDoesntHave('roleGrants.role', fn (Builder $roles) => $roles->where('code', '!=', RoleCode::Student));
    }

    /** @return array{issuer: string, subject: string, student_code: string, user_id: string} */
    private function mapping(string $issuer, string $subject): array
    {
        abort_unless($issuer === config('student-sso.issuer') && trim($issuer) !== '' && trim($subject) !== '', 403);
        $mappings = config('student-sso.mappings');
        abort_unless(is_array($mappings) && array_is_list($mappings), 403);

        $match = null;
        foreach ($mappings as $index => $row) {
            abort_unless(is_array($row), 403);
            if (($row['issuer'] ?? null) === $issuer && ($row['subject'] ?? null) === $subject) {
                abort_if($match !== null, 403);
                $match = $index;
            }
        }

        abort_if($match === null, 403);
        $mapping = $mappings[$match];
        $code = $mapping['student_code'] ?? null;
        $id = $mapping['user_id'] ?? null;
        abort_unless(is_string($code) && trim($code) !== '' && is_string($id) && Str::isUuid($id), 403);

        foreach ($mappings as $index => $row) {
            if ($index === $match) {
                continue;
            }

            abort_if(($row['student_code'] ?? null) === $code, 403);
            abort_if(is_string($row['user_id'] ?? null) && strcasecmp($row['user_id'], $id) === 0, 403);
        }

        return $mapping;
    }
}
