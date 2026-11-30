<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * These tables already record created_at; they only lacked the update instant.
     *
     * @var list<string>
     */
    private const TABLES = [
        'notifications',
        'material_versions',
        'grading_policies',
    ];

    public function up(): void
    {
        foreach (self::TABLES as $name) {
            Schema::table($name, function (Blueprint $table): void {
                $table->timestampTz('updated_at')->nullable();
            });
        }
    }

    public function down(): void
    {
        throw new LogicException('Domain write instants are forward-only; use a reviewed forward fix or restore.');
    }
};
