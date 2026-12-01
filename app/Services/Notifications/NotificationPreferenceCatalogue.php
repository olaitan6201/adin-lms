<?php

namespace App\Services\Notifications;

use App\Enums\NotificationCadence;
use App\Enums\NotificationCategory;
use App\Enums\NotificationChannel;

/**
 * The notification settings copy and the defaults a saved account starts from,
 * taken from the prototype view shared-notification-settings-panels.js.
 */
final class NotificationPreferenceCatalogue
{
    /**
     * Prototype categories in prototype order.
     *
     * @var list<array{category: NotificationCategory, label: string, description: string}>
     */
    public const CATEGORIES = [
        [
            'category' => NotificationCategory::Assignments,
            'label' => 'Assignments and submissions',
            'description' => 'New assignments, deadline reminders and submission receipts.',
        ],
        [
            'category' => NotificationCategory::Results,
            'label' => 'Results and grading',
            'description' => 'Published results, moderation outcomes and grade changes.',
        ],
        [
            'category' => NotificationCategory::Examinations,
            'label' => 'Examinations',
            'description' => 'Invigilation schedules, access windows and candidate instructions.',
        ],
        [
            'category' => NotificationCategory::Announcements,
            'label' => 'Announcements and messages',
            'description' => 'Course announcements, forum replies and direct messages.',
        ],
        [
            'category' => NotificationCategory::Security,
            'label' => 'Security and access',
            'description' => 'New device sign-in, password changes and MFA enrolment.',
        ],
        [
            'category' => NotificationCategory::Approvals,
            'label' => 'Approvals and escalations',
            'description' => 'Items waiting for a decision and items escalated to the next officer.',
        ],
    ];

    /**
     * Prototype channel captions in prototype order, keyed by wire value.
     *
     * @var array<string, string>
     */
    public const CHANNEL_LABELS = [
        NotificationChannel::Email->value => 'Email',
        NotificationChannel::Push->value => 'Push notification',
        NotificationChannel::Sms->value => 'SMS',
    ];

    /**
     * Prototype digest captions in prototype order, keyed by wire value.
     *
     * @var array<string, string>
     */
    public const CADENCE_LABELS = [
        NotificationCadence::Immediate->value => 'Immediate',
        NotificationCadence::Daily->value => 'Daily',
        NotificationCadence::Weekly->value => 'Weekly',
    ];

    /**
     * Quiet-hours switch rows in prototype order.
     *
     * @var list<array{key: string, label: string, description: string}>
     */
    public const SWITCHES = [
        [
            'key' => 'institutional_notices',
            'label' => 'Announcements from the institution',
            'description' => 'Announcements posted to every active account instead of a single course.',
        ],
        [
            'key' => 'course_notices',
            'label' => 'Course announcements only',
            'description' => 'Announcements posted to a course you teach or are registered for.',
        ],
        [
            'key' => 'security_breaks_through',
            'label' => 'Security notices always break through quiet hours',
            'description' => 'A security notice released under this account skips the digest and goes out at once.',
        ],
        [
            'key' => 'weekly_digest',
            'label' => 'Weekly administrative digest',
            'description' => 'Families set to Weekly are released on the next Friday at the end of the quiet window.',
        ],
    ];

    public const QUIET_FROM = '21:00';

    public const QUIET_TO = '07:00';

    /**
     * The digest a family falls back to when an account never chose one, kept in
     * step with the prototype where every family opens on Immediate.
     */
    public const DEFAULT_CADENCE = NotificationCadence::Immediate;

    /**
     * Told to the operator for a channel ChannelTransport has no job for. The
     * %s placeholder takes the prototype channel caption.
     */
    public const TRANSPORT_UNAVAILABLE = '%s has no delivery transport in this portal. Nothing leaves the portal on'
        .' this channel yet, so the saved selection takes effect only once a transport is registered.';

    /**
     * Channel defaults per notice family from the prototype, keyed by wire
     * value; no family starts with its email channel muted.
     *
     * @var array<string, array<string, bool>>
     */
    public const DEFAULT_CHANNELS = [
        NotificationCategory::Assignments->value => [
            NotificationChannel::Email->value => true,
            NotificationChannel::Push->value => true,
            NotificationChannel::Sms->value => false,
        ],
        NotificationCategory::Results->value => [
            NotificationChannel::Email->value => true,
            NotificationChannel::Push->value => true,
            NotificationChannel::Sms->value => true,
        ],
        NotificationCategory::Examinations->value => [
            NotificationChannel::Email->value => true,
            NotificationChannel::Push->value => true,
            NotificationChannel::Sms->value => false,
        ],
        NotificationCategory::Announcements->value => [
            NotificationChannel::Email->value => true,
            NotificationChannel::Push->value => false,
            NotificationChannel::Sms->value => false,
        ],
        NotificationCategory::Security->value => [
            NotificationChannel::Email->value => true,
            NotificationChannel::Push->value => true,
            NotificationChannel::Sms->value => true,
        ],
        NotificationCategory::Approvals->value => [
            NotificationChannel::Email->value => true,
            NotificationChannel::Push->value => false,
            NotificationChannel::Sms->value => false,
        ],
    ];

    /**
     * Quiet-hours switch defaults. The two announcement-scope switches stay on
     * so an account keeps receiving the notices the portal sends today.
     *
     * @var array<string, bool>
     */
    public const DEFAULT_SWITCHES = [
        'institutional_notices' => true,
        'course_notices' => true,
        'security_breaks_through' => true,
        'weekly_digest' => false,
    ];
}
