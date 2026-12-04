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
        Schema::table('assignments', function (Blueprint $table): void {
            $table->boolean('issue_receipt')->default(true);
            $table->boolean('return_marked_script')->default(true);
            $table->boolean('allow_comment_thread')->default(true);
            $table->boolean('show_rubric_before_submission')->default(false);
        });

        Schema::table('submission_versions', function (Blueprint $table): void {
            $table->string('receipt')->nullable()->change();
        });
    }

    public function down(): void
    {
        $missing = DB::table('submission_versions')->whereNull('receipt')->pluck('id');
        foreach ($missing as $id) {
            DB::table('submission_versions')->where('id', $id)->update(['receipt' => (string) Str::uuid7()]);
        }

        Schema::table('assignments', function (Blueprint $table): void {
            $table->dropColumn([
                'issue_receipt',
                'return_marked_script',
                'allow_comment_thread',
                'show_rubric_before_submission',
            ]);
        });

        Schema::table('submission_versions', function (Blueprint $table): void {
            $table->string('receipt')->change();
        });
    }
};
