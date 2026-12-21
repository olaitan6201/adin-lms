-- Shape of the 21 read-only views the institutional e-portal publishes over its own academic tables.
-- The portal exports each view with a stand-in table of this same column list, so this file is the
-- published contract written as plain tables: a test can stand the feed up on sqlite without a live
-- MySQL. Types are normalised to the portable set (revision counters stay integer so ordering holds);
-- the portal's own widths carry no meaning here. No rows and no institutional data live in this file.
-- Each table's PRIMARY KEY is PortalViewContract::KEYS, so a fixture that published two rows for one
-- record is refused here rather than silently read as two records.

CREATE TABLE `academic_sessions` (
  `session_code` text
, `label` text
, `starts_on` text
, `ends_on` text
, `is_current` integer
, `census_date` text
, `status` text
, `source_revision` integer
, `last_seen_at` text
, PRIMARY KEY (`session_code`)
);

CREATE TABLE `applications` (
  `application_reference` text
, `applicant_name` text
, `applicant_email` text
, `programme_code` text
, `pathway_code` text
, `entry_session_code` text
, `entry_mode` text
, `status` text
, `offer_reference` text
, `offer_conditions` text
, `decision_date` text
, `student_code` text
, `source_revision` integer
, `last_seen_at` text
, PRIMARY KEY (`application_reference`)
);

CREATE TABLE `cohorts` (
  `cohort_code` text
, `label` text
, `programme_code` text
, `intake_session_code` text
, `intake_year` integer
, `expected_headcount` text
, `status` text
, `source_revision` integer
, `last_seen_at` text
, PRIMARY KEY (`cohort_code`)
);

CREATE TABLE `courses` (
  `course_code` text
, `title` text
, `short_title` text
, `owning_department_code` text
, `credit_units` numeric
, `level_code` text
, `description` text
, `learning_outcomes` text
, `level_of_study` text
, `status` text
, `valid_from` text
, `valid_to` text
, `source_revision` integer
, `last_seen_at` text
, PRIMARY KEY (`course_code`)
);

CREATE TABLE `departments` (
  `department_code` text
, `faculty_code` text
, `name` text
, `short_name` text
, `head_staff_code` text
, `department_email` text
, `campus_code` text
, `status` text
, `valid_from` text
, `valid_to` text
, `source_revision` integer
, `last_seen_at` text
, PRIMARY KEY (`department_code`)
);

CREATE TABLE `enrolments` (
  `student_code` text
, `offering_code` text
, `registration_code` text
, `status` text
, `enrolled_at` text
, `completed_at` text
, `source_revision` integer
, `last_seen_at` text
, PRIMARY KEY (`student_code`, `offering_code`)
);

CREATE TABLE `faculties` (
  `faculty_code` text
, `name` text
, `short_name` text
, `dean_staff_code` text
, `faculty_email` text
, `campus_code` text
, `status` text
, `valid_from` text
, `valid_to` text
, `source_revision` integer
, `last_seen_at` text
, PRIMARY KEY (`faculty_code`)
);

CREATE TABLE `file_objects` (
  `file_key` text
, `file_name` text
, `mime_type` text
, `byte_size` integer
, `sha256` text
, `download_url` text
, `updated_at` text
, `source_revision` integer
, `last_seen_at` text
, PRIMARY KEY (`file_key`)
);

CREATE TABLE `institution` (
  `institution_code` text
, `legal_name` text
, `displayed_name` text
, `short_name` text
, `motto` text
, `institutional_email` text
, `website_url` text
, `postal_address` text
, `city` text
, `country_code` text
, `timezone` text
, `academic_year_starts_on` text
, `logo_file_key` text
, `source_revision` integer
, `last_seen_at` text
, PRIMARY KEY (`institution_code`)
);

CREATE TABLE `offerings` (
  `offering_code` text
, `course_code` text
, `academic_session_code` text
, `term_code` text
, `section_code` text
, `title` text
, `delivery_mode` text
, `campus_code` text
, `mode_of_study` text
, `planned_capacity` text
, `registered_count` integer
, `coordinator_staff_code` text
, `teaching_start_date` text
, `teaching_end_date` text
, `status` text
, `source_revision` integer
, `last_seen_at` text
, PRIMARY KEY (`offering_code`)
);

CREATE TABLE `offering_requirements` (
  `link_key` text
, `offering_code` text
, `requirement_key` text
, `substitution_reason` text
, `approved_by_staff_code` text
, `approved_at` text
, `source_revision` integer
, `last_seen_at` text
, PRIMARY KEY (`link_key`)
);

CREATE TABLE `programmes` (
  `programme_code` text
, `title` text
, `short_title` text
, `award_code` text
, `award_title` text
, `level_of_study` text
, `mode_of_study` text
, `owning_faculty_code` text
, `owning_department_code` text
, `accreditation_reference` text
, `normal_duration_years` integer
, `minimum_duration_years` integer
, `maximum_duration_years` integer
, `status` text
, `valid_from` text
, `valid_to` text
, `source_revision` integer
, `last_seen_at` text
, PRIMARY KEY (`programme_code`)
);

CREATE TABLE `programme_levels` (
  `programme_code` text
, `level_code` text
, `label` text
, `position` integer
, `normal_duration_years` integer
, `status` text
, `source_revision` integer
, `last_seen_at` text
, PRIMARY KEY (`programme_code`, `level_code`)
);

CREATE TABLE `programme_pathways` (
  `pathway_code` text
, `programme_code` text
, `specialization_code` text
, `name` text
, `status` text
, `valid_from` text
, `valid_to` text
, `source_revision` integer
, `last_seen_at` text
, PRIMARY KEY (`pathway_code`)
);

CREATE TABLE `programme_requirements` (
  `requirement_key` text
, `programme_code` text
, `pathway_code` text
, `level_code` text
, `course_code` text
, `category` text
, `requirement_mode` text
, `credit_units` numeric
, `semester_position` integer
, `is_compulsory` integer
, `group_code` text
, `valid_from` text
, `valid_to` text
, `source_revision` integer
, `last_seen_at` text
, PRIMARY KEY (`requirement_key`)
);

CREATE TABLE `staff` (
  `staff_code` text
, `full_name` text
, `honorific` text
, `post_name` text
, `grade_code` text
, `institutional_email` text
, `phone` text
, `primary_department_code` text
, `primary_faculty_code` text
, `staff_category` text
, `appointment_type` text
, `status` text
, `teaching_eligible` integer
, `photo_file_key` text
, `valid_from` text
, `valid_to` text
, `source_revision` integer
, `last_seen_at` text
, PRIMARY KEY (`staff_code`)
);

CREATE TABLE `staff_role_assignments` (
  `assignment_key` text
, `staff_code` text
, `role_code` text
, `scope_kind` text
, `scope_code` text
, `valid_from` text
, `valid_to` text
, `source_revision` integer
, `last_seen_at` text
, PRIMARY KEY (`assignment_key`)
);

CREATE TABLE `students` (
  `student_code` text
, `matric_number` text
, `full_name` text
, `preferred_name` text
, `institutional_email` text
, `personal_email` text
, `mobile_phone` text
, `gender` text
, `date_of_birth` text
, `nationality_code` text
, `entry_year` integer
, `entry_mode` text
, `programme_code` text
, `level_code` text
, `cohort_code` text
, `status` text
, `status_detail` text
, `access_requirement_code` text
, `photo_file_key` text
, `valid_from` text
, `valid_to` text
, `source_revision` numeric
, `last_seen_at` text
, PRIMARY KEY (`student_code`)
);

CREATE TABLE `student_account_links` (
  `student_code` text
, `directory_account` text
, `institutional_email` text
, `oidc_issuer` text
, `oidc_subject` text
, `authentication_status` text
, `last_verified_at` text
, `source_revision` integer
, `last_seen_at` text
, PRIMARY KEY (`student_code`)
);

CREATE TABLE `student_registrations` (
  `registration_code` text
, `student_code` text
, `academic_session_code` text
, `programme_code` text
, `pathway_code` text
, `level_code` text
, `cohort_code` text
, `registration_status` text
, `clearance_status` text
, `effective_from` text
, `effective_to` text
, `source_revision` integer
, `last_seen_at` text
, PRIMARY KEY (`registration_code`)
);

CREATE TABLE `terms` (
  `term_code` text
, `session_code` text
, `position` integer
, `label` text
, `academic_year` integer
, `starts_on` text
, `ends_on` text
, `teaching_weeks` integer
, `status` text
, `source_revision` integer
, `last_seen_at` text
, PRIMARY KEY (`term_code`)
);

