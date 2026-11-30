<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Rewrite the audit trail entries whose subject prefix named the record in prose instead of the
 * table that stores it, so one reader can resolve any subject_key against the schema.
 */
return new class extends Migration
{
    /** @var array<string, string> the hand-written prefix => the table the row actually lives in */
    private const RENAMES = [
        'user' => 'users',
        'student' => 'students',
        'lecturer' => 'lecturers',
        'offering' => 'offerings',
        'session' => 'auth_sessions',
        'post' => 'posts',
        'study-group' => 'study_groups',
    ];

    public function up(): void
    {
        foreach (self::RENAMES as $prefix => $table) {
            // The prefixes are closed constants, never request input, and a table name cannot
            // contain a colon, so the literal replacement cannot reach beyond the prefix itself.
            DB::table('audit_logs')
                ->where('subject_key', 'like', $prefix.':%')
                ->update(['subject_key' => DB::raw("replace(subject_key, '{$prefix}:', '{$table}:')")]);
        }
    }

    public function down(): void
    {
        throw new LogicException('Audit subject keys are forward-only; the unified prefixes cannot be split back safely. Restore from backup instead.');
    }
};
