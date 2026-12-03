import {
    Bell,
    BookOpen,
    CalendarDays,
    ChartNoAxesCombined,
    LayoutDashboard,
    Video,
} from 'lucide-react';

import type { NavigationGroup } from './navigationGroups';

/** The prototype lecturer rail, restricted to destinations the app serves today. */
export function lecturerNavigationGroups(
    dashboardHref: string,
    coursesHref: string | undefined,
    classroomHref: string | undefined,
    calendarHref: string | undefined,
    reportsHref: string | undefined,
    notificationHref: string | undefined,
): NavigationGroup[] {
    const groups: NavigationGroup[] = [
        {
            label: 'Overview',
            links: [{ label: 'Dashboard', href: dashboardHref, Icon: LayoutDashboard }],
        },
        {
            label: 'Teaching',
            links: [
                ...(coursesHref
                    ? [{ label: 'My courses', href: coursesHref, Icon: BookOpen }]
                    : []),
                ...(classroomHref
                    ? [{ label: 'Live classroom', href: classroomHref, Icon: Video }]
                    : []),
            ],
        },
        {
            label: 'Engagement',
            links: [
                ...(calendarHref
                    ? [{ label: 'Calendar', href: calendarHref, Icon: CalendarDays }]
                    : []),
                ...(reportsHref
                    ? [{ label: 'Reports', href: reportsHref, Icon: ChartNoAxesCombined }]
                    : []),
            ],
        },
        {
            label: 'Personal',
            links: notificationHref
                ? [{ label: 'Notification settings', href: notificationHref, Icon: Bell }]
                : [],
        },
    ];

    return groups.filter(group => group.links.length > 0);
}
