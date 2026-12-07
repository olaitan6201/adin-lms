import {
    Award,
    Bell,
    BookOpen,
    CalendarDays,
    ClipboardList,
    Download,
    LayoutDashboard,
    LogIn,
    MessageSquare,
    Timer,
} from 'lucide-react';

import type { NavigationGroup } from './navigationGroups';

/**
 * The prototype student rail (`.agents/prototype/src/assets/js/app/roles.js:105`), restricted to the
 * destinations the app serves today: the player is reached from a course, so it has no rail row.
 */
export function studentNavigationGroups(
    dashboardHref: string,
    coursesHref: string | undefined,
    checkInHref: string | undefined,
    downloadsHref: string | undefined,
    assignmentsHref: string | undefined,
    examsHref: string | undefined,
    resultsHref: string | undefined,
    inboxHref: string | undefined,
    calendarHref: string | undefined,
    notificationHref: string | undefined,
): NavigationGroup[] {
    const group = (label: string, links: NavigationGroup['links']): NavigationGroup => ({ label, links });
    const row = (label: string, href: string | undefined, Icon: NavigationGroup['links'][number]['Icon']) =>
        href ? [{ label, href, Icon }] : [];

    return [
        group('Overview', [{ label: 'Dashboard', href: dashboardHref, Icon: LayoutDashboard }]),
        group('Learning', [
            ...row('My courses', coursesHref, BookOpen),
            ...row('Check in', checkInHref, LogIn),
            ...row('Offline downloads', downloadsHref, Download),
        ]),
        group('Assessment', [
            ...row('Assignments', assignmentsHref, ClipboardList),
            ...row('Exam hall', examsHref, Timer),
            ...row('Results', resultsHref, Award),
        ]),
        group('Engagement', [
            ...row('Communication', inboxHref, MessageSquare),
            ...row('Calendar', calendarHref, CalendarDays),
        ]),
        group('Personal', [
            ...row('Notification settings', notificationHref, Bell),
        ]),
    ].filter(section => section.links.length > 0);
}
