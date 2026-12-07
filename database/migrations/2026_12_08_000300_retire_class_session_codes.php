<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Attendance is recorded by staff or imported from the provider bridge, so a class holds no secret.
 *
 * `classes.session_code` carried the shared code the learner check-in desk redeemed: an officer issued a
 * `{COURSE}-XXXXXX` string, read it out in class and a learner typed it in to mark themselves present. That
 * desk is retired (2e97c4f), and nothing else in the application ever redeemed the code, so the column had no
 * reader left. Manual entry and the signed bridge import both remain, and they record `manual`/`provider`
 * rather than this column. No attendance row references it.
 *
 * The column is nullable with no index, foreign key, check or generated column over it, so every supported
 * engine drops it in place.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('classes', 'session_code')) {
            return;
        }

        Schema::table('classes', function (Blueprint $table): void {
            $table->dropColumn('session_code');
        });
    }

    public function down(): void
    {
        throw new LogicException('Class session codes are retired forward-only with the learner check-in desk.');
    }
};
