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
        Schema::create('bookings', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('slot_id')->constrained('booking_slots');
            $table->foreignUuid('student_id')->constrained('students');
            $table->string('state', 32);
            $table->string('purpose', 500)->nullable();
            $table->string('decision_note', 500)->nullable();
            $table->foreignUuid('decided_by')->nullable()->constrained('users');
            $table->timestampTz('decided_at')->nullable();
            $table->timestampTz('cancelled_at')->nullable();
            $table->timestampsTz();
            $table->unique(['slot_id', 'student_id'], 'bookings_slot_student_uq');
            $table->index(['student_id', 'state'], 'bookings_student_state_idx');
            $table->index(['state', 'created_at'], 'bookings_state_created_idx');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('bookings');
    }
};
