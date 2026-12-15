<?php

namespace App\Enums\Assessment;

/**
 * What the examination hall records about a sitting.
 *
 * The wire value is the stored `audit_logs.action` string and the response value; a candidate's browser may
 * only report the events in {@see self::reportable()}, because the platform writes the rest. Nothing here
 * carries readable copy — the desk words these outcomes, and a reworded sentence is not a stored value.
 */
enum IntegrityEvent: string
{
    case PageHidden = 'exam.page_hidden';
    case FullscreenExit = 'exam.fullscreen_exit';
    case WindowBlur = 'exam.window_blur';
    case CopyAttempt = 'exam.copy_attempt';
    case PrintAttempt = 'exam.print_attempt';
    case DevToolsOpen = 'exam.devtools_open';
    case Acknowledged = 'exam.rules_acknowledged';
    case AutoSubmitted = 'exam.auto_submitted';
    case Reviewed = 'exam.signal_reviewed';
    case PolicySet = 'exam.integrity_configured';
    case SebClient = 'exam.seb_client';
    case SebRefused = 'exam.seb_refused';

    /**
     * The events a candidate's own browser is allowed to report against a live attempt.
     *
     * @return list<string>
     */
    public static function reportable(): array
    {
        return [
            self::PageHidden->value,
            self::FullscreenExit->value,
            self::WindowBlur->value,
            self::CopyAttempt->value,
            self::PrintAttempt->value,
            self::DevToolsOpen->value,
        ];
    }

    /** The words an invigilator reads for this outcome; the stored value never changes with them. */
    public function label(): string
    {
        return match ($this) {
            self::PageHidden => 'Left the paper',
            self::FullscreenExit => 'Left full screen',
            self::WindowBlur => 'Focus left the window',
            self::CopyAttempt => 'Copy or right-click attempted',
            self::PrintAttempt => 'Print attempted',
            self::DevToolsOpen => 'Developer tools opened',
            self::Acknowledged => 'Exam rules accepted',
            self::AutoSubmitted => 'Paper ended by the hall',
            self::Reviewed => 'Integrity signal reviewed',
            self::PolicySet => 'Integrity policy updated',
            self::SebClient => 'Sat inside Safe Exam Browser',
            self::SebRefused => 'Turned away for not running the permitted Safe Exam Browser build',
        };
    }
}
