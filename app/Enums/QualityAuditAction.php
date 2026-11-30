<?php

namespace App\Enums;

/** Audit outcomes written by the QA desk; every value lands in `audit_logs.action`. */
enum QualityAuditAction: string
{
    case ChecksRun = 'quality.checks.run';
    case FindingRecorded = 'quality.finding.recorded';
    case FindingReopened = 'quality.finding.reopened';
    case FindingDecided = 'quality.finding.decided';
    case ReportExported = 'quality.report.exported';
}
