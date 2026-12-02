<?php

namespace App\Services\Identity;

use App\Enums\AccountStatus;
use App\Enums\RoleCode;
use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;

final class AccountDirectory
{
    /**
     * The search term matches names, emails, staff and student identifiers and the faculty or
     * department name a grant is anchored to, so the desk's placeholder reads true. The
     * viewing administrator never sees the setup super-admin accounts or their own record.
     *
     * @return Builder<User>
     */
    public function query(string $term, ?AccountStatus $status = null, ?RoleCode $role = null, ?User $actor = null): Builder
    {
        return User::query()
            ->with([
                'roleGrants.role',
                'lecturer:id,user_id,staff_number',
                'student:id,user_id,matric_number',
            ])
            ->when($actor !== null, fn (Builder $accounts): Builder => $accounts
                ->whereDoesntHave('roleGrants.role', fn (Builder $grants): Builder => $grants->where('code', RoleCode::SuperAdmin))
                ->whereKeyNot($actor->getKey()))
            ->when($status !== null, fn (Builder $accounts): Builder => $accounts->where('status', $status))
            ->when($role !== null, fn (Builder $accounts): Builder => $accounts->whereHas(
                'roleGrants.role',
                fn (Builder $grants): Builder => $grants->where('code', $role),
            ))
            ->when($term !== '', function (Builder $accounts) use ($term): void {
                $accounts->where(function (Builder $matching) use ($term): void {
                    $matching->whereLike('full_name', "%$term%")
                        ->orWhereLike('email', "%$term%")
                        ->orWhereHas('lecturer', fn (Builder $staff): Builder => $staff->whereLike('staff_number', "%$term%"))
                        ->orWhereHas('student', fn (Builder $learners): Builder => $learners->whereLike('matric_number', "%$term%"))
                        ->orWhereHas('roleGrants.accessScope.faculty', fn (Builder $units): Builder => $units->whereLike('name', "%$term%"))
                        ->orWhereHas('roleGrants.accessScope.department', fn (Builder $units): Builder => $units->whereLike('name', "%$term%"));
                });
            });
    }

    public function search(string $term, ?AccountStatus $status = null, ?RoleCode $role = null, ?User $actor = null): LengthAwarePaginator
    {
        return $this->query($term, $status, $role, $actor)
            ->orderBy('email')
            ->paginate(40, ['id', 'email', 'full_name', 'status'])
            ->withQueryString();
    }
}
