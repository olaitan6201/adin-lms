<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * One row per reviewer per submission under review: who was booked, which revision they hold, the state the
 * booking is in, and the review itself once written.
 *
 * `alias` is the number that stands in for the reviewer in front of the author, written when the pairing is made
 * so the reviewers of one script agree on who is which, and stored beside the reviewer's own booking so a
 * lecturer can always decode it. Only the response boundary turns the number into the words "Reviewer 2".
 *
 * A reviewer is a roster row, or a whole study group where the assignment is group work. `reviewer_enrolment_id`
 * and `reviewer_group_id` carry those two shapes the same way `submissions` already carries an individual or a
 * team: one of them null, and each composite unique binding only the half that is filled in. `submitted_by`
 * records the account that actually wrote the review, which a group booking needs and a staff trail asks for.
 * `assignment_id` is carried beside the version for the same reason `assessment_scores` carries its item: the
 * desk counts a whole assignment's bookings in one indexed read instead of joining back through submissions.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('submission_reviews', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('assignment_id')->constrained('assignments');
            $table->foreignUuid('submission_version_id')->constrained('submission_versions');
            $table->foreignUuid('reviewer_enrolment_id')->nullable()->constrained('enrolments');
            $table->foreignUuid('reviewer_group_id')->nullable()->constrained('study_groups');
            $table->unsignedTinyInteger('alias');
            $table->string('state');
            $table->jsonb('rubric_selections')->nullable();
            $table->text('comment')->nullable();
            $table->decimal('points', 24, 8)->nullable();
            $table->timestampTz('assigned_at');
            $table->timestampTz('submitted_at')->nullable();
            $table->foreignUuid('submitted_by')->nullable()->constrained('users');
            $table->timestampTz('declined_at')->nullable();
            $table->foreignUuid('declined_by')->nullable()->constrained('users');
            $table->timestampsTz();
            $table->unique(['submission_version_id', 'reviewer_enrolment_id'], 'submission_reviews_version_reviewer_uq');
            $table->unique(['submission_version_id', 'reviewer_group_id'], 'submission_reviews_version_team_uq');
            $table->unique(['submission_version_id', 'alias'], 'submission_reviews_version_alias_uq');
            $table->index(['reviewer_enrolment_id', 'state'], 'submission_reviews_reviewer_state_idx');
            $table->index(['reviewer_group_id', 'state'], 'submission_reviews_team_state_idx');
            $table->index(['assignment_id', 'state'], 'submission_reviews_assignment_state_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('submission_reviews');
    }
};
