<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A frame the examination hall kept from a candidate's camera, and the promise about how long it lasts.
 *
 * The picture itself lives on the private academic disk; this table is the index that makes it readable
 * by the only people it was ever promised to — those who mark the paper. `checksum` follows the
 * `files.checksum` idiom: the platform hashes the bytes as it writes them, and a reader re-hashes before
 * serving, so a frame is refused if anything replaced it under its key. `expires_at` is stored per row
 * rather than computed at read time because the retention the candidate was told about cannot stretch
 * when an operator later raises the configured window.
 *
 * `trigger` is the platform's own word for why the frame exists — the paper opened, or the interval
 * ticked — and never the candidate's: the browser names nothing here. The attempt cascade is deliberate:
 * when a sitting's history is lawfully erased the frames go with it, while ordinary academic history
 * rows that merely reference the attempt are untouched by this table.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('attempt_observations', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('examination_attempt_id')->constrained('examination_attempts')->cascadeOnDelete();
            $table->string('object_key', 191);
            $table->char('checksum', 64);
            $table->unsignedInteger('bytes');
            $table->string('trigger', 32);
            $table->timestampTz('captured_at');
            $table->timestampTz('expires_at');
            $table->timestampsTz();
            $table->index('checksum', 'attempt_observations_checksum_idx');
            $table->index(['examination_attempt_id', 'captured_at'], 'attempt_observations_attempt_captured_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('attempt_observations');
    }
};
