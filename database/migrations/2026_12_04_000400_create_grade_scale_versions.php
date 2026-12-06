<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('grade_scale_versions', function (Blueprint $table): void {
            // The primary key is stated before the self-referencing key below: PostgreSQL runs the commands in
            // order, so the key has to exist before a foreign key can point at it. MySQL and SQLite fold both
            // into the create statement and ignore the order.
            $table->uuid('id');
            $table->primary('id');
            $table->integer('version');
            $table->json('boundaries');
            $table->foreignUuid('created_by')->constrained('users');
            $table->foreignUuid('supersedes_id')->nullable()->constrained('grade_scale_versions');
            $table->timestamps();
            $table->unique('version', 'grade_scale_versions_version_uq');
        });

        Schema::table('grading_policies', function (Blueprint $table): void {
            $table->integer('grade_scale_version')->nullable();
        });

        $legacy = DB::table('system_configuration')->where('key', 'assessment.grade_boundaries')->first();
        if ($legacy === null || $legacy->updated_by === null) {
            return;
        }

        $boundaries = json_decode((string) $legacy->value, true)['boundaries'] ?? null;
        if (is_array($boundaries) && $boundaries !== []) {
            DB::table('grade_scale_versions')->insert([
                'id' => (string) Str::uuid7(),
                'version' => 1,
                'boundaries' => json_encode($boundaries, JSON_THROW_ON_ERROR),
                'created_by' => $legacy->updated_by,
                'created_at' => $legacy->updated_at ?? now(),
                'updated_at' => $legacy->updated_at ?? now(),
            ]);
        }

        DB::table('system_configuration')->where('key', 'assessment.grade_boundaries')->delete();
    }

    public function down(): void
    {
        Schema::table('grading_policies', function (Blueprint $table): void {
            $table->dropColumn('grade_scale_version');
        });

        Schema::dropIfExists('grade_scale_versions');
    }
};
