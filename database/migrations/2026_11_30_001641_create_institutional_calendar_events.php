<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Institutional dates an authorised operator records on the calendar desk.
     *
     * Teaching sessions, assessment deadlines and examinations keep their own
     * domain tables and are read from there; this store holds the dates that
     * belong to no other record, such as vacation and matriculation dates.
     */
    public function up(): void
    {
        Schema::create('calendar_events', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('title');
            $table->string('kind');
            $table->timestampTz('starts_at');
            $table->string('reference')->nullable();
            $table->foreignUuid('recorded_by')->nullable()->constrained('users');
            $table->timestampsTz();
            $table->index(['starts_at', 'id'], 'calendar_events_starts_at_idx');
            $table->unique(['title', 'starts_at'], 'calendar_events_title_starts_at_uq');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('calendar_events');
    }
};
