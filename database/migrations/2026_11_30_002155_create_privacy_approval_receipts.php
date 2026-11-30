<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * A privacy approval is a record an officer holds and a second officer spends, so it keeps its
     * own table instead of borrowing a row from the append-only audit ledger. `open_token` carries
     * the natural uniqueness of an approval that has not been spent yet; it is cleared on execution
     * so a later approval for the same case and scope can be recorded, and a nullable column keeps
     * the constraint portable across PostgreSQL, MySQL and SQLite where partial indexes differ.
     */
    public function up(): void
    {
        Schema::create('privacy_approval_receipts', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('subject_id')->constrained('users');
            $table->string('operation', 64);
            $table->string('reference', 64);
            $table->foreignUuid('recorded_by')->constrained('users');
            $table->timestampTz('recorded_at');
            $table->unsignedSmallInteger('retention_days')->nullable();
            $table->string('open_token')->nullable();
            $table->foreignUuid('executed_by')->nullable()->constrained('users');
            $table->timestampTz('executed_at')->nullable();
            $table->unique('open_token', 'privacy_approval_receipts_open_reference_uq');
            $table->index(['subject_id', 'recorded_at'], 'privacy_approval_receipts_subject_recorded_idx');
            $table->index(['recorded_by', 'executed_at'], 'privacy_approval_receipts_recorder_executed_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('privacy_approval_receipts');
    }
};
