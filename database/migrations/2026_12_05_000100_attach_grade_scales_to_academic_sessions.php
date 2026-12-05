<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * An admission set is the academic session a learner was admitted into; the entry cohort names the
 * programme and level inside it. A scale therefore belongs to the session, and a cohort only carries
 * one when it is deliberately graded differently. Rows saved before this migration were written per
 * cohort, so they are collapsed onto the session they belong to.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('grade_scale_versions', function (Blueprint $table): void {
            $table->foreignUuid('academic_session_id')->nullable()->after('entry_cohort_id')->constrained();
            $table->index(['academic_session_id', 'version'], 'grade_scale_versions_session_version_idx');
        });

        $this->collapseCohortScalesOntoSessions();
    }

    public function down(): void
    {
        throw new LogicException('Grade scales attach to academic sessions; this migration is forward-only.');
    }

    private function collapseCohortScalesOntoSessions(): void
    {
        $latest = [];
        $rows = DB::table('grade_scale_versions')
            ->whereNotNull('entry_cohort_id')
            ->orderBy('version')
            ->get();
        foreach ($rows as $row) {
            $latest[$row->entry_cohort_id] = $row;
        }

        $canonical = [];
        foreach ($latest as $cohort => $row) {
            $session = DB::table('curriculum_adoption_decisions')
                ->where('entry_cohort_id', $cohort)
                ->orderByDesc('recorded_at')
                ->value('academic_session_id');
            if ($session !== null) {
                $canonical[$session] ??= $row;
            }
        }

        foreach ($canonical as $session => $row) {
            $cohorts = DB::table('curriculum_adoption_decisions')
                ->where('academic_session_id', $session)
                ->whereNotNull('entry_cohort_id')
                ->pluck('entry_cohort_id')
                ->unique()
                ->all();

            DB::table('grade_scale_versions')->whereIn('entry_cohort_id', $cohorts)->update(['supersedes_id' => null]);
            DB::table('grade_scale_versions')->whereIn('entry_cohort_id', $cohorts)->delete();

            DB::table('grade_scale_versions')->insert([
                'id' => (string) Str::uuid7(),
                'version' => 1,
                'entry_cohort_id' => null,
                'academic_session_id' => $session,
                'boundaries' => $row->boundaries,
                'created_by' => $row->created_by,
                'supersedes_id' => null,
                'created_at' => $row->created_at,
                'updated_at' => now(),
            ]);
        }
    }
};
