<?php

namespace App\Enums;

/**
 * The notice families an account can choose to receive, matching the
 * notification settings prototype categories. Values are persisted on
 * notification_preferences.category.
 */
enum NotificationCategory: string
{
    case Assignments = 'assignments';
    case Results = 'results';
    case Examinations = 'examinations';
    case Announcements = 'announcements';
    case Security = 'security';
    case Approvals = 'approvals';

    /**
     * Notice-scanner event-key prefixes mapped to the family they belong to.
     *
     * @var array<string, self>
     */
    private const EVENT_FAMILIES = [
        'assignment' => self::Assignments,
        'deadline' => self::Assignments,
        'submission' => self::Assignments,
        'result' => self::Results,
        'exam' => self::Examinations,
        'announcement' => self::Announcements,
        'classroom' => self::Announcements,
        'admin' => self::Announcements,
        'security' => self::Security,
        'session' => self::Security,
        'approval' => self::Approvals,
        'escalation' => self::Approvals,
    ];

    public static function forEventKey(string $eventKey): ?self
    {
        return self::EVENT_FAMILIES[explode(':', $eventKey, 2)[0]] ?? null;
    }

    /**
     * Families the portal produces notices for today. Security notices are stored preferences with no
     * producer yet; approvals carries the meeting requests waiting on a lecturer's decision.
     *
     * @return list<string>
     */
    public static function producedValues(): array
    {
        return [
            self::Assignments->value,
            self::Results->value,
            self::Examinations->value,
            self::Announcements->value,
            self::Approvals->value,
        ];
    }

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
