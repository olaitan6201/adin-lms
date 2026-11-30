<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Persisted compliance runs, the evidence row each check produced and the findings
     * derived from failed checks. Every table is append-only history for the QA desk.
     */
    public function up(): void
    {
        Schema::create('quality_runs', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->unsignedInteger('sequence')->unique();
            $table->string('scope');
            $table->string('state');
            $table->foreignUuid('actor_id')->nullable()->constrained('users');
            $table->timestampTz('completed_at')->nullable();
            $table->timestampsTz();
            $table->index(['state', 'completed_at'], 'quality_runs_state_completed_at_idx');
        });

        Schema::create('quality_check_results', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('run_id')->constrained('quality_runs');
            $table->string('check_code');
            $table->string('state');
            $table->string('subject_key');
            $table->string('course_label');
            $table->string('area');
            $table->text('rule');
            $table->string('evidence');
            $table->timestampsTz();
            $table->unique(['run_id', 'check_code', 'subject_key'], 'quality_check_results_run_check_subject_uq');
            $table->index(['run_id', 'state'], 'quality_check_results_run_state_idx');
        });

        Schema::create('quality_findings', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('check_code');
            $table->string('subject_key');
            $table->string('title');
            $table->string('severity');
            $table->string('state');
            $table->string('course_label');
            $table->foreignUuid('owner_id')->nullable()->constrained('users');
            $table->foreignUuid('raised_by')->nullable()->constrained('users');
            $table->timestampTz('first_recorded_at');
            $table->timestampTz('last_seen_at');
            $table->foreignUuid('last_run_id')->nullable()->constrained('quality_runs');
            $table->timestampTz('resolved_at')->nullable();
            $table->foreignUuid('resolved_by')->nullable()->constrained('users');
            $table->timestampsTz();
            $table->unique(['check_code', 'subject_key'], 'quality_findings_check_subject_uq');
            $table->index(['state', 'severity'], 'quality_findings_state_severity_idx');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        throw new LogicException('Quality compliance history is forward-only; restore from backup instead of dropping runs.');
    }
};
