<?php

namespace Tests\Support;

use App\Enums\RoleCode;
use App\Enums\ScopeType;
use App\Models\Offering;
use App\Models\User;
use App\Services\Authority\ChangeRoleGrant;
use Database\Seeders\AuthoritySeeder;

/**
 * Sign in as an account whose authority is bound to one surface rather than the institution, so a desk
 * can be shown to refuse a reference that is merely scoped narrowly.
 */
trait ScopedGrants
{
    private function granting(RoleCode $role, Offering $offering, ScopeType $scope = ScopeType::Offering): User
    {
        $user = User::factory()->create();
        $this->seed(AuthoritySeeder::class);
        app(ChangeRoleGrant::class)->apply($user->id, $role, $scope->key($offering->id), false);
        $this->actingAs($user)->withSession(['security.mfa_user' => $user->id]);

        return $user;
    }
}
