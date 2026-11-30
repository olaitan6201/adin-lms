<?php

namespace App\Enums;

/**
 * The four reporting scopes the reports desk reads the same measures at, from the
 * institution down to one learner. The backing value is the tab id carried in the
 * URL, so each scope is individually reachable and shareable.
 */
enum ReportScope: string
{
    case Institution = 'institution';
    case Unit = 'faculty';
    case Course = 'course';
    case Learner = 'student';

    /** The tab label the desk publishes for this scope. */
    public function label(): string
    {
        return match ($this) {
            self::Institution => 'Institution',
            self::Unit => 'Faculty and department',
            self::Course => 'Course',
            self::Learner => 'Student',
        };
    }

    /**
     * The measures this scope can publish. ReportScopes removes the ones the
     * audience is not entitled to read, so the published set is never wider.
     *
     * @return list<ReportFamily>
     */
    public function families(): array
    {
        return match ($this) {
            self::Institution => [ReportFamily::Activity, ReportFamily::InstitutionUsage],
            self::Unit => [ReportFamily::Activity, ReportFamily::Completion, ReportFamily::Engagement],
            self::Course => [ReportFamily::Completion, ReportFamily::Engagement, ReportFamily::Attendance, ReportFamily::Examinations],
            self::Learner => [ReportFamily::Activity],
        };
    }

    /** The sentence the tab publishes above its measures. */
    public function blurb(): string
    {
        return match ($this) {
            self::Institution => 'Populations, registrations and recorded activity across the whole institution.',
            self::Unit => 'The same measures rolled up by faculty and department.',
            self::Course => 'Measures for every course offering inside your reporting scope.',
            self::Learner => 'Progress, lesson and attendance records for each learner in your reporting scope.',
        };
    }
}
