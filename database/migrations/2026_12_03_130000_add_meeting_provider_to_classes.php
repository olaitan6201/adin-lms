<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Sessions gain a conferencing provider and the room this portal minted for
     * it. Every pre-existing HTTPS link becomes a custom link, so legacy rows
     * keep their URL and join behaviour without being reclassified by host.
     */
    public function up(): void
    {
        Schema::table('classes', function (Blueprint $table): void {
            $table->string('meeting_provider', 32)->nullable()->after('meeting_url');
            $table->string('meeting_room')->nullable()->after('meeting_provider');
        });

        DB::table('classes')->whereNotNull('meeting_url')->update(['meeting_provider' => 'custom']);
    }

    public function down(): void
    {
        Schema::table('classes', function (Blueprint $table): void {
            $table->dropColumn(['meeting_provider', 'meeting_room']);
        });
    }
};
