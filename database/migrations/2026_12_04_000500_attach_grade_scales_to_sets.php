<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('grade_scale_versions', function (Blueprint $table): void {
            $table->dropUnique('grade_scale_versions_version_uq');
            $table->foreignUuid('entry_cohort_id')->nullable()->after('supersedes_id')->constrained();
            $table->unique(['entry_cohort_id', 'version'], 'grade_scale_versions_set_version_uq');
        });

        // MySQL serves the policy foreign key from the unique index, so give it its own index
        // before the unique is replaced with the per-set one.
        Schema::table('grade_boundaries', function (Blueprint $table): void {
            $table->index('policy_id', 'grade_boundaries_policy_id_index');
        });

        Schema::table('grade_boundaries', function (Blueprint $table): void {
            $table->dropUnique('grade_boundaries_policy_minimum_percent_uq');
            $table->foreignUuid('entry_cohort_id')->nullable()->after('policy_id')->constrained();
            $table->unique(['policy_id', 'entry_cohort_id', 'minimum_percent'], 'grade_boundaries_policy_set_minimum_uq');
        });

        Schema::table('grading_policies', function (Blueprint $table): void {
            $table->json('scale_versions')->nullable()->after('grade_scale_version');
        });
    }

    public function down(): void
    {
        throw new LogicException('Grade scales attach to admission sets; this migration is forward-only.');
    }
};
