<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * What a similarity check concluded, and which pair produced it.
 *
 * A report belongs to one submission version and nothing else: the comparison set is the other hand-ins
 * of that one assignment, so the row carries its assignment and offering alongside. Those two columns
 * look redundant next to the version, and they are the point. Reading the cohort out of the version each
 * time leaves the institutional boundary implicit in a chain of joins; stating it lets the writer refuse
 * a comparator that does not belong to the same course, and lets a later audit ask the database instead
 * of trusting the service.
 *
 * originality_matches is the readable half of the report. The other side is a version identifier, never
 * a name, because whether a reader may learn whose script matched is decided at the door that serves it.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('originality_reports', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('submission_version_id')->constrained('submission_versions');
            $table->foreignUuid('assignment_id')->constrained('assignments');
            $table->foreignUuid('offering_id')->constrained('offerings');
            $table->string('engine', 64);
            $table->string('state', 32);
            $table->unsignedTinyInteger('score')->nullable();
            $table->jsonb('findings')->nullable();
            $table->timestampTz('checked_at')->nullable();
            $table->timestampsTz();
            $table->unique('submission_version_id', 'originality_reports_version_uq');
            $table->index(['assignment_id', 'state'], 'originality_reports_assignment_state_idx');
            $table->index(['offering_id', 'assignment_id'], 'originality_reports_offering_assignment_idx');
        });

        Schema::create('originality_matches', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('report_id')->constrained('originality_reports');
            $table->foreignUuid('against_submission_version_id')->constrained('submission_versions');
            $table->unsignedTinyInteger('score');
            $table->jsonb('evidence')->nullable();
            $table->timestampsTz();
            $table->unique(
                ['report_id', 'against_submission_version_id'],
                'originality_matches_report_against_uq',
            );
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('originality_matches');
        Schema::dropIfExists('originality_reports');
    }
};
