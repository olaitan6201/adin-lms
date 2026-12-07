<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Whether the questions of a sitting are handed out in an order other than the blueprint's.
     *
     * The scheduling desk used to offer one shuffle switch, so the column keeps the existing sittings
     * unshuffled and a new sitting answers for itself.
     */
    public function up(): void
    {
        Schema::table('examinations', function (Blueprint $table): void {
            $table->boolean('shuffle_questions')->default(false)->after('shuffle_options');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('examinations', function (Blueprint $table): void {
            $table->dropColumn('shuffle_questions');
        });
    }
};
