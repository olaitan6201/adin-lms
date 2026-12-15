<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Peer review is a setting on the assignment beside the ones that already steer hand-in and return, and it
 * is stored the same way `accepted_formats` and `late_policy` are: one jsonb column the desk reads whole.
 * It stays nullable rather than defaulted so an assignment that has never been given a review plan reads as
 * having none, instead of carrying a placeholder the desk would have to second-guess.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('assignments', function (Blueprint $table): void {
            $table->jsonb('peer_review')->nullable()->after('late_policy');
        });
    }

    public function down(): void
    {
        Schema::table('assignments', function (Blueprint $table): void {
            $table->dropColumn('peer_review');
        });
    }
};
