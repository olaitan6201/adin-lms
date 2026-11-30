<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * These tables already record created_at; they only lacked the update instant.
     *
     * @var list<string>
     */
    private const TABLES = [
        'notifications',
        'material_versions',
        'grading_policies',
        'courses',
        'entry_cohorts',
        'curriculum_choice_groups',
        'curriculum_choice_options',
        'offering_curriculum_courses',
        'placement_updates',
        'enrolment_academic_contexts',
        'official_registrations',
    ];

    public function up(): void
    {
        foreach (self::TABLES as $name) {
            Schema::table($name, function (Blueprint $table): void {
                $table->timestampTz('updated_at')->nullable();
            });
        }
    }

    public function down(): void
    {
        throw new LogicException('Domain write instants are forward-only; use a reviewed forward fix or restore.');
    }
};
