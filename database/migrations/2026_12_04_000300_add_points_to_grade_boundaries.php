<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('grade_boundaries', function (Blueprint $table): void {
            $table->decimal('points', 24, 8)->nullable()->after('grade');
        });
    }

    public function down(): void
    {
        Schema::table('grade_boundaries', function (Blueprint $table): void {
            $table->dropColumn('points');
        });
    }
};
