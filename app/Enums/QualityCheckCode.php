<?php

namespace App\Enums;

/**
 * The compliance rules the QA desk can prove from institutional records. A rule appears here
 * only when a check reads persisted columns; nothing in this set infers an unstated fact.
 */
enum QualityCheckCode: string
{
    case CourseOutline = 'course_outline';
    case OutcomeMapping = 'outcome_mapping';
    case TeachingMaterials = 'teaching_materials';
    case AssessmentPlan = 'assessment_plan';
    case ApprovalTrail = 'approval_trail';
    case InstructorAllocation = 'instructor_allocation';

    /** Prototype panel column: the compliance area the rule belongs to. */
    public function area(): string
    {
        return match ($this) {
            self::CourseOutline => 'Course outline',
            self::OutcomeMapping => 'Outcome mapping',
            self::TeachingMaterials => 'Teaching materials',
            self::AssessmentPlan => 'Assessment plan',
            self::ApprovalTrail => 'Approval trail',
            self::InstructorAllocation => 'Instructor allocation',
        };
    }

    /** Prototype panel column: the rule stated as the record it verifies. */
    public function rule(): string
    {
        return match ($this) {
            self::CourseOutline => 'An approved catalogue entry carries a recorded course outline.',
            self::OutcomeMapping => 'Every course outcome maps to at least one programme outcome.',
            self::TeachingMaterials => 'Every lesson material has a current version a registered student can open.',
            self::AssessmentPlan => 'Grading policy item weights total 100 per cent.',
            self::ApprovalTrail => 'An approved catalogue version exists before an offering is published.',
            self::InstructorAllocation => 'Every published offering has an assigned instructor.',
        };
    }

    /** Finding copy recorded when the check fails. */
    public function findingTitle(): string
    {
        return match ($this) {
            self::CourseOutline => 'Approved catalogue entry has no recorded outline',
            self::OutcomeMapping => 'Course outcomes are not mapped to programme outcomes',
            self::TeachingMaterials => 'Lesson material has no openable version',
            self::AssessmentPlan => 'Assessment weights do not total 100 per cent',
            self::ApprovalTrail => 'Offering published without an approved catalogue version',
            self::InstructorAllocation => 'Published offering has no instructor',
        };
    }

    public function severity(): QualityFindingSeverity
    {
        return match ($this) {
            self::AssessmentPlan, self::ApprovalTrail, self::InstructorAllocation => QualityFindingSeverity::High,
            self::OutcomeMapping => QualityFindingSeverity::Medium,
            self::CourseOutline, self::TeachingMaterials => QualityFindingSeverity::Low,
        };
    }
}
