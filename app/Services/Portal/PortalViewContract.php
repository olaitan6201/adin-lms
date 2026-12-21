<?php

namespace App\Services\Portal;

use DomainException;

/**
 * The published shape of the institutional e-portal read-only feed.
 *
 * The portal exposes 21 views over its own academic tables, each projecting its base records into
 * this LMS's vocabulary and each ending with the same revision tail. This class is the only place a
 * portal identifier is written down: every read goes through it, so a caller can never put a raw
 * string — or anything derived from one — into a table or column slot. A view the portal has renamed
 * or dropped shows up here as a thrown DomainException rather than a silent NULL.
 *
 * The order of each list is the exported column order. {@see self::KEYS} states, view by view, which of
 * those columns identify one published record: several views are associations, so no single leading column
 * names their rows, and a reader that assumed one would page over a real feed by an incomplete order.
 */
final class PortalViewContract
{
    /** The two columns every published view carries, in this order, after its own fields. */
    public const TAIL = ['source_revision', 'last_seen_at'];

    /**
     * @var array<string, list<string>>
     */
    public const VIEWS = [
        'academic_sessions' => ['session_code', 'label', 'starts_on', 'ends_on', 'is_current', 'census_date', 'status', 'source_revision', 'last_seen_at'],
        'applications' => ['application_reference', 'applicant_name', 'applicant_email', 'programme_code', 'pathway_code', 'entry_session_code', 'entry_mode', 'status', 'offer_reference', 'offer_conditions', 'decision_date', 'student_code', 'source_revision', 'last_seen_at'],
        'cohorts' => ['cohort_code', 'label', 'programme_code', 'intake_session_code', 'intake_year', 'expected_headcount', 'status', 'source_revision', 'last_seen_at'],
        'courses' => ['course_code', 'title', 'short_title', 'owning_department_code', 'credit_units', 'level_code', 'description', 'learning_outcomes', 'level_of_study', 'status', 'valid_from', 'valid_to', 'source_revision', 'last_seen_at'],
        'departments' => ['department_code', 'faculty_code', 'name', 'short_name', 'head_staff_code', 'department_email', 'campus_code', 'status', 'valid_from', 'valid_to', 'source_revision', 'last_seen_at'],
        'enrolments' => ['student_code', 'offering_code', 'registration_code', 'status', 'enrolled_at', 'completed_at', 'source_revision', 'last_seen_at'],
        'faculties' => ['faculty_code', 'name', 'short_name', 'dean_staff_code', 'faculty_email', 'campus_code', 'status', 'valid_from', 'valid_to', 'source_revision', 'last_seen_at'],
        'file_objects' => ['file_key', 'file_name', 'mime_type', 'byte_size', 'sha256', 'download_url', 'updated_at', 'source_revision', 'last_seen_at'],
        'institution' => ['institution_code', 'legal_name', 'displayed_name', 'short_name', 'motto', 'institutional_email', 'website_url', 'postal_address', 'city', 'country_code', 'timezone', 'academic_year_starts_on', 'logo_file_key', 'source_revision', 'last_seen_at'],
        'offerings' => ['offering_code', 'course_code', 'academic_session_code', 'term_code', 'section_code', 'title', 'delivery_mode', 'campus_code', 'mode_of_study', 'planned_capacity', 'registered_count', 'coordinator_staff_code', 'teaching_start_date', 'teaching_end_date', 'status', 'source_revision', 'last_seen_at'],
        'offering_requirements' => ['link_key', 'offering_code', 'requirement_key', 'substitution_reason', 'approved_by_staff_code', 'approved_at', 'source_revision', 'last_seen_at'],
        'programmes' => ['programme_code', 'title', 'short_title', 'award_code', 'award_title', 'level_of_study', 'mode_of_study', 'owning_faculty_code', 'owning_department_code', 'accreditation_reference', 'normal_duration_years', 'minimum_duration_years', 'maximum_duration_years', 'status', 'valid_from', 'valid_to', 'source_revision', 'last_seen_at'],
        'programme_levels' => ['programme_code', 'level_code', 'label', 'position', 'normal_duration_years', 'status', 'source_revision', 'last_seen_at'],
        'programme_pathways' => ['pathway_code', 'programme_code', 'specialization_code', 'name', 'status', 'valid_from', 'valid_to', 'source_revision', 'last_seen_at'],
        'programme_requirements' => ['requirement_key', 'programme_code', 'pathway_code', 'level_code', 'course_code', 'category', 'requirement_mode', 'credit_units', 'semester_position', 'is_compulsory', 'group_code', 'valid_from', 'valid_to', 'source_revision', 'last_seen_at'],
        'staff' => ['staff_code', 'full_name', 'honorific', 'post_name', 'grade_code', 'institutional_email', 'phone', 'primary_department_code', 'primary_faculty_code', 'staff_category', 'appointment_type', 'status', 'teaching_eligible', 'photo_file_key', 'valid_from', 'valid_to', 'source_revision', 'last_seen_at'],
        'staff_role_assignments' => ['assignment_key', 'staff_code', 'role_code', 'scope_kind', 'scope_code', 'valid_from', 'valid_to', 'source_revision', 'last_seen_at'],
        'students' => ['student_code', 'matric_number', 'full_name', 'preferred_name', 'institutional_email', 'personal_email', 'mobile_phone', 'gender', 'date_of_birth', 'nationality_code', 'entry_year', 'entry_mode', 'programme_code', 'level_code', 'cohort_code', 'status', 'status_detail', 'access_requirement_code', 'photo_file_key', 'valid_from', 'valid_to', 'source_revision', 'last_seen_at'],
        'student_account_links' => ['student_code', 'directory_account', 'institutional_email', 'oidc_issuer', 'oidc_subject', 'authentication_status', 'last_verified_at', 'source_revision', 'last_seen_at'],
        'student_registrations' => ['registration_code', 'student_code', 'academic_session_code', 'programme_code', 'pathway_code', 'level_code', 'cohort_code', 'registration_status', 'clearance_status', 'effective_from', 'effective_to', 'source_revision', 'last_seen_at'],
        'terms' => ['term_code', 'session_code', 'position', 'label', 'academic_year', 'starts_on', 'ends_on', 'teaching_weeks', 'status', 'source_revision', 'last_seen_at'],
    ];

    /**
     * The columns that name one published record, in the order a reader breaks a revision tie on.
     *
     * An association view has no single identifying column: the portal publishes a learner's place in an
     * offering, and a programme's standing at a level, as one row whose parts are only meaningful together.
     * Declaring each key in full is what lets a walk order rows without collapsing two records into one.
     *
     * @var array<string, list<string>>
     */
    public const KEYS = [
        'academic_sessions' => ['session_code'],
        'applications' => ['application_reference'],
        'cohorts' => ['cohort_code'],
        'courses' => ['course_code'],
        'departments' => ['department_code'],
        'enrolments' => ['student_code', 'offering_code'],
        'faculties' => ['faculty_code'],
        'file_objects' => ['file_key'],
        'institution' => ['institution_code'],
        'offerings' => ['offering_code'],
        'offering_requirements' => ['link_key'],
        'programmes' => ['programme_code'],
        'programme_levels' => ['programme_code', 'level_code'],
        'programme_pathways' => ['pathway_code'],
        'programme_requirements' => ['requirement_key'],
        'staff' => ['staff_code'],
        'staff_role_assignments' => ['assignment_key'],
        'students' => ['student_code'],
        'student_account_links' => ['student_code'],
        'student_registrations' => ['registration_code'],
        'terms' => ['term_code'],
    ];

    /**
     * @return list<string>
     */
    public static function views(): array
    {
        return array_keys(self::VIEWS);
    }

    public static function has(string $view): bool
    {
        return array_key_exists($view, self::VIEWS);
    }

    /**
     * @return list<string>
     */
    public static function columns(string $view): array
    {
        return self::VIEWS[self::assertKnown($view)];
    }

    /**
     * The columns a reader pages on, so a paged hydration walk stays deterministic when several rows share a
     * source revision, and a reported row names itself completely.
     *
     * A view with no declared key is a contract gap rather than a licence to guess: the leading exported
     * column of an association identifies one of its sides, and ordering by it silently ties every row of a
     * multi-row association together.
     *
     * @return list<string>
     */
    public static function keyColumns(string $view): array
    {
        $key = self::KEYS[self::assertKnown($view)] ?? null;
        if ($key === null) {
            throw new DomainException("Portal view {$view} declares no key columns.");
        }

        return $key;
    }

    /**
     * Whether a view publishes a column at all, for callers that treat an optional field such as status as
     * absent rather than NULL. Views that have no such column have no opinion about it.
     */
    public static function publishes(string $view, string $column): bool
    {
        return in_array($column, self::columns($view), true);
    }

    public static function assertKnown(string $view): string
    {
        if (! self::has($view)) {
            throw new DomainException("Unknown portal view: {$view}.");
        }

        return $view;
    }
}
