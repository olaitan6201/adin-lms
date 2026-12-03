<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Lesson activity classification and the quizzes a lesson's manuscript links to. The body already
 * carries `` /assessments#item-<uuid> `` links from the manuscript editor; the link table makes
 * them countable without re-reading prose on every checklist read.
 */
return new class extends Migration
{
    private const LINK = '~#item-([0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12})~i';

    public function up(): void
    {
        Schema::table('modules', function (Blueprint $table): void {
            $table->string('activity_type')->nullable()->after('kind');
        });

        Schema::create('module_quizzes', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('module_id')->constrained('modules');
            $table->foreignUuid('assessment_item_id')->constrained('assessment_items');
            $table->unique(['module_id', 'assessment_item_id'], 'module_quizzes_module_item_uq');
            $table->timestamps();
        });

        $this->backfill();
    }

    public function down(): void
    {
        Schema::dropIfExists('module_quizzes');

        Schema::table('modules', function (Blueprint $table): void {
            $table->dropColumn('activity_type');
        });
    }

    private function backfill(): void
    {
        $modules = DB::table('modules')
            ->whereNotNull('body')
            ->where('body', 'like', '%#item-%')
            ->select(['id', 'offering_id', 'body'])
            ->orderBy('id')
            ->cursor();

        foreach ($modules as $module) {
            preg_match_all(self::LINK, (string) $module->body, $matches);
            $links = array_values(array_unique(array_map('strtolower', $matches[1])));

            if ($links === []) {
                continue;
            }

            $quizzes = DB::table('assessment_items')
                ->join('gradebooks', 'gradebooks.id', '=', 'assessment_items.gradebook_id')
                ->join('examinations', 'examinations.item_id', '=', 'assessment_items.id')
                ->where('gradebooks.offering_id', $module->offering_id)
                ->whereIn('assessment_items.id', $links)
                ->pluck('assessment_items.id');

            foreach ($quizzes as $quiz) {
                DB::table('module_quizzes')->insert([
                    'id' => (string) Str::uuid7(),
                    'module_id' => $module->id,
                    'assessment_item_id' => $quiz,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }
        }
    }
};
