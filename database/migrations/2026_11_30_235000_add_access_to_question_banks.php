<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Question banks carry the prototype's Access badge. Existing banks are open, which is the
     * prototype's value for a lecturer-readable bank; officers-only banks are marked restricted.
     */
    public function up(): void
    {
        Schema::table('question_banks', function (Blueprint $table): void {
            $table->string('access')->default('open');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('question_banks', function (Blueprint $table): void {
            $table->dropColumn('access');
        });
    }
};
