<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Institutional administrators inherit the examinations capability so they reach the assessment
 * desks. Authority is read from the persisted role matrix, so deployed databases need the row even
 * though the role catalogue now declares it. Fresh installs seed from the catalogue after migrating;
 * this migration then finds nothing to add.
 */
return new class extends Migration
{
    public function up(): void
    {
        $role = DB::table('roles')->where('code', 'institutional_admin')->value('id');
        $permission = DB::table('permissions')->where('code', 'examinations.manage')->value('id');
        if ($role === null || $permission === null) {
            return;
        }

        $exists = DB::table('role_permissions')
            ->where('role_id', $role)
            ->where('permission_id', $permission)
            ->exists();
        if ($exists) {
            return;
        }

        DB::table('role_permissions')->insert([
            'id' => (string) Str::uuid7(),
            'role_id' => $role,
            'permission_id' => $permission,
        ]);
    }

    public function down(): void
    {
        throw new LogicException('Institutional administrators keep the examinations capability; this migration is forward-only.');
    }
};
