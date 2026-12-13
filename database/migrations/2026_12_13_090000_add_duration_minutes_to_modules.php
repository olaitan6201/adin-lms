<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * How long a lesson is meant to take. The planned length belongs to the lesson itself, not to its
 * materials, so the player can state it next to the activity kind the way the course sheet does.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('modules', function (Blueprint $table): void {
            $table->unsignedSmallInteger('duration_minutes')->nullable()->after('activity_type');
        });
    }

    public function down(): void
    {
        Schema::table('modules', function (Blueprint $table): void {
            $table->dropColumn('duration_minutes');
        });
    }
};
