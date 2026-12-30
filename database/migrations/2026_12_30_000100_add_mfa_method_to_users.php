<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Records the one sign-in factor an account chose to enroll, so the choice survives verification
 * and backup-code recovery without being inferred from whichever credentials happen to exist.
 *
 * Only accounts with an active authenticator (an unexpired-free TOTP credential) are backfilled,
 * because a pending setup was never completed and must remain free to choose either method.
 */
return new class extends Migration
{
    private const COLUMN = 'mfa_method';

    public function up(): void
    {
        if (! Schema::hasColumn('users', self::COLUMN)) {
            Schema::table('users', function (Blueprint $table): void {
                $table->string(self::COLUMN, 32)->nullable();
            });
        }

        DB::table('users')
            ->whereNull(self::COLUMN)
            ->whereExists(function ($query): void {
                $query->select(DB::raw(1))
                    ->from('credentials')
                    ->whereColumn('credentials.user_id', 'users.id')
                    ->where('credentials.kind', 'totp')
                    ->whereNull('credentials.expires_at');
            })
            ->update([self::COLUMN => 'authenticator']);
    }

    public function down(): void
    {
        if (Schema::hasColumn('users', self::COLUMN)) {
            Schema::table('users', function (Blueprint $table): void {
                $table->dropColumn(self::COLUMN);
            });
        }
    }
};
