<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('assessment_components', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('gradebook_id')->constrained('gradebooks');
            $table->string('title');
            $table->decimal('weight_percent', 24, 8);
            $table->unsignedInteger('position');
            $table->timestampsTz();
            $table->unique(['gradebook_id', 'title'], 'assessment_components_gradebook_title_uq');
            $table->index(['gradebook_id', 'position'], 'assessment_components_gradebook_position_idx');
        });

        Schema::table('assessment_items', function (Blueprint $table): void {
            $table->foreignUuid('component_id')->nullable()->constrained('assessment_components');
        });
    }

    public function down(): void
    {
        Schema::table('assessment_items', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('component_id');
        });

        Schema::dropIfExists('assessment_components');
    }
};
