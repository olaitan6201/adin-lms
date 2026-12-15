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
        Schema::create('booking_slots', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('lecturer_id')->constrained('lecturers');
            $table->foreignUuid('offering_id')->nullable()->constrained('offerings');
            $table->string('topic');
            $table->text('brief')->nullable();
            $table->timestampTz('starts_at');
            $table->timestampTz('ends_at');
            $table->unsignedSmallInteger('duration_minutes');
            $table->unsignedTinyInteger('capacity')->default(1);
            $table->string('meeting_provider', 32)->nullable();
            $table->string('meeting_room')->nullable();
            $table->text('meeting_url')->nullable();
            $table->timestampTz('withdrawn_at')->nullable();
            $table->timestampsTz();
            $table->unique(['lecturer_id', 'starts_at'], 'booking_slots_lecturer_starts_at_uq');
            $table->index(['offering_id', 'starts_at'], 'booking_slots_offering_starts_at_idx');
            $table->index(['lecturer_id', 'withdrawn_at'], 'booking_slots_lecturer_withdrawn_idx');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('booking_slots');
    }
};
