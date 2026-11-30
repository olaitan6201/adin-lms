<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Versioned gradebook release records: each publish of a course sheet is an immutable version
     * naming the actor, the released result revisions and the reason carried into the audit trail.
     */
    public function up(): void
    {
        Schema::create('gradebook_publications', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('gradebook_id')->constrained();
            $table->unsignedInteger('version');
            $table->foreignUuid('released_by')->constrained('users');
            $table->timestampTz('released_at');
            $table->unsignedInteger('results');
            $table->text('reason');
            $table->json('snapshot');
            $table->unique(['gradebook_id', 'version'], 'gradebook_publications_book_version_uq');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('gradebook_publications');
    }
};
