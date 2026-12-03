<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('allocation_requests', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('lecturer_id')->constrained('lecturers');
            $table->foreignUuid('offering_id')->constrained('offerings');
            $table->string('note', 500)->nullable();
            $table->timestamps();
            $table->index(['lecturer_id', 'offering_id']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('allocation_requests');
    }
};
