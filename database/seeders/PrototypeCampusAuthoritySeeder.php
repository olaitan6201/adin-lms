<?php

namespace Database\Seeders;

use App\Enums\RoleCode;
use App\Enums\ScopeType;
use App\Models\User;
use App\Services\Authority\ChangeRoleGrant;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use LogicException;

/**
 * Deans and heads of department for the prototype campus, so every faculty shows an
 * active head and the structure health check finds all seven departments covered.
 * The existing Dean Demo grant on the Faculty of Science is left as granted.
 */
final class PrototypeCampusAuthoritySeeder extends Seeder
{
    public function run(ChangeRoleGrant $grants): void
    {
        if (! app()->environment('local')) {
            throw new LogicException('The prototype campus is for the local demo database only.');
        }
        if (DB::table('role_grants')->join('users', 'users.id', '=', 'role_grants.user_id')
            ->where('users.email', 'prototype.head.bsc@demo.example.test')->exists()) {
            return;
        }

        $faculties = DB::table('faculties')->pluck('id', 'code');
        $departments = DB::table('departments')->pluck('id', 'code');
        $deans = [
            'FA' => ['prototype.dean.arts@demo.example.test', 'Dr. Ngozi Iweru'],
            'FB' => ['prototype.dean.social@demo.example.test', 'Dr. Chika Anyaoku'],
        ];
        foreach ($deans as $code => [$email, $name]) {
            $grants->apply($this->staff($email, $name)->id, RoleCode::Dean, ScopeType::Faculty->key($faculties[$code]), false);
        }
        $heads = [
            'BSC' => ['prototype.head.bsc@demo.example.test', 'Dr. Folake Adeyemi'],
            'CHM' => ['prototype.head.chm@demo.example.test', 'Dr. Emeka Nwosu'],
            'ENG' => ['prototype.head.eng@demo.example.test', 'Dr. Aisha Bello'],
            'EDM' => ['prototype.head.edm@demo.example.test', 'Dr. Peter Danjuma'],
            'ACC' => ['prototype.head.acc@demo.example.test', 'Dr. Maryam Ojo'],
            'ECN' => ['prototype.head.ecn@demo.example.test', 'Dr. Segun Chukwu'],
        ];
        foreach ($heads as $code => [$email, $name]) {
            $grants->apply($this->staff($email, $name)->id, RoleCode::HeadOfDepartment, ScopeType::Department->key($departments[$code]), false);
        }
    }

    private function staff(string $email, string $name): User
    {
        return User::where('email', $email)->first() ?? User::factory()->create(['email' => $email, 'full_name' => $name]);
    }
}
