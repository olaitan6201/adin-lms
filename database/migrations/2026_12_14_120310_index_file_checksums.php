<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * An index over the SHA-256 the platform has stored for every uploaded file since the baseline.
 *
 * `files.checksum` is written by PrivateScripts, PrivateFigures and PrivateUpload, and until now it was
 * compared in exactly one place — a portal photograph match — which looked the row up by primary key and
 * never needed an index. Exact-duplicate detection needs the reverse lookup: given the checksum of a
 * handed-in script, what else in the repository is byte-for-byte the same? Without an index that is a
 * sequential scan of every file the institution has ever accepted, and it runs on each hand-in.
 *
 * The index is not unique on purpose. The same approved template legitimately reaches the platform from
 * several learners, and a replayed roster import re-presents a file it has stored before; both are the
 * same bytes and neither is a duplicate submission.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasIndex('files', 'files_checksum_idx')) {
            return;
        }

        Schema::table('files', function (Blueprint $table): void {
            $table->index('checksum', 'files_checksum_idx');
        });
    }

    public function down(): void
    {
        Schema::table('files', function (Blueprint $table): void {
            $table->dropIndex('files_checksum_idx');
        });
    }
};
