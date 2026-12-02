<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * One lecturer answers for an offering; the other allocated lecturers assist. The lead is also
     * an allocation row, so every read that asks "who teaches this offering" keeps working, and the
     * nullable column leaves existing offerings unassigned until an officer names a lead.
     */
    public function up(): void
    {
        Schema::table('offerings', function (Blueprint $table): void {
            $table->foreignUuid('lead_lecturer_id')->nullable()->constrained('lecturers');
        });
    }

    public function down(): void
    {
        Schema::table('offerings', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('lead_lecturer_id');
        });
    }
};
