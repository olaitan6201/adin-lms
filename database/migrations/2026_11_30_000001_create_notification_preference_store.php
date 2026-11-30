<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Per-account notification preferences: which notice family may reach which
 * channel, how often it is batched, the quiet-hours window and the digest and
 * announcement-scope switches. Device signing is served by auth_sessions.
 */
return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('notification_preferences', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('user_id')->constrained('users');
            $table->string('category');
            $table->string('cadence');
            $table->timestampTz('created_at');
            $table->timestampTz('updated_at');
            $table->unique(['user_id', 'category'], 'notification_preferences_user_category_uq');
        });

        Schema::create('notification_preference_channels', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            // The generated name would be 67 characters, past MySQL's 64-character identifier limit.
            $table->foreignUuid('notification_preference_id')
                ->constrained('notification_preferences', 'id', 'notification_pref_channels_pref_id_fk');
            $table->string('channel');
            $table->boolean('enabled')->default(false);
            $table->timestampTz('created_at');
            $table->timestampTz('updated_at');
            $table->unique(
                ['notification_preference_id', 'channel'],
                'notification_preference_channels_preference_channel_uq',
            );
        });

        Schema::create('notification_quiet_hours', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('user_id')->unique()->constrained('users');
            $table->boolean('enabled')->default(true);
            $table->char('quiet_from', 5);
            $table->char('quiet_to', 5);
            $table->boolean('institutional_notices')->default(true);
            $table->boolean('course_notices')->default(true);
            $table->boolean('security_breaks_through')->default(true);
            $table->boolean('weekly_digest')->default(false);
            $table->timestampTz('created_at');
            $table->timestampTz('updated_at');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::drop('notification_quiet_hours');
        Schema::drop('notification_preference_channels');
        Schema::drop('notification_preferences');
    }
};
