<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        if (DB::getDriverName() !== 'sqlite') {
            return;
        }

        // Adding the lead lecturer foreign key rebuilt offerings on SQLite and
        // dropped the publication triggers the baseline schema installed.
        $condition = "NEW.status <> 'published' OR (NEW.curriculum_course_id IS NOT NULL AND NEW.semester_id IS NOT NULL AND NEW.section IS NOT NULL AND NEW.delivery_mode IS NOT NULL AND NEW.approved_by IS NOT NULL AND NEW.approved_at IS NOT NULL)";

        foreach (['INSERT', 'UPDATE'] as $event) {
            DB::statement("DROP TRIGGER IF EXISTS offerings_valid_{$event}");
            DB::statement("CREATE TRIGGER offerings_valid_{$event} BEFORE {$event} ON offerings
                WHEN NOT ({$condition}) BEGIN SELECT RAISE(ABORT, 'Invalid offerings row'); END");
        }
    }

    public function down(): void
    {
        throw new LogicException('Offerings publication triggers are forward-only; use a reviewed forward fix or restore.');
    }
};
