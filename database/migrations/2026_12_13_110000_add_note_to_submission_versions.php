<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A hand-in can carry a short note addressed to the marker beside the work itself. The typed answer is a
 * separate column governed by the assignment's own byte limit, so the note needs its own place: without it a
 * learner could only explain a submission by writing into the answer.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('submission_versions', function (Blueprint $table): void {
            $table->text('note')->nullable()->after('body');
        });
    }

    public function down(): void
    {
        Schema::table('submission_versions', function (Blueprint $table): void {
            $table->dropColumn('note');
        });
    }
};
