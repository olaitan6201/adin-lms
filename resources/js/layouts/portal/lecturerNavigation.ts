import {
    Bell,
    BookOpen,
    CalendarCheck,
    CalendarClock,
    CalendarDays,
    ChartNoAxesCombined,
    ClipboardList,
    LayoutDashboard,
    Timer,
    Video,
} from 'lucide-react';

import type { NavigationGroup } from './navigationGroups';

type PickerDestination = {
    href: string;
    picker?: NavigationGroup['links'][number]['picker'];
};

/** The prototype lecturer rail, restricted to destinations the app serves today. */
export function lecturerNavigationGroups(
    dashboardHref: string,
    coursesHref: string | undefined,
    assignments: PickerDestination | undefined,
    cbt: PickerDestination | undefined,
    classroom: PickerDestination | undefined,
    attendance: PickerDestination | undefined,
    gradebook: PickerDestination | undefined,
    availabilityHref: string | undefined,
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
                ...(classroom
                    ? [{ label: 'Live classroom', href: classroom.href, picker: classroom.picker, Icon: Video }]
                    : []),
                ...(availabilityHref
                    ? [{ label: 'My availability', href: availabilityHref, Icon: CalendarClock }]
                    : []),
            ],
        },
        {
            label: 'Assessment',
            links: [
                ...(assignments
                    ? [{ label: 'Assignments and marking', href: assignments.href, picker: assignments.picker, Icon: ClipboardList }]
                    : []),
                ...(cbt
                    ? [{ label: 'CBT examinations', href: cbt.href, Icon: Timer }]
                    : []),
                ...(attendance
                    ? [{ label: 'Attendance', href: attendance.href, picker: attendance.picker, Icon: CalendarCheck }]
                    : []),
                ...(gradebook
                    ? [{ label: 'Gradebook', href: gradebook.href, picker: gradebook.picker, Icon: ChartNoAxesCombined }]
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
