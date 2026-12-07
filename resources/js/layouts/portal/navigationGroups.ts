import {
    Bell,
    BookOpen,
    Building2,
    CalendarDays,
    ChartNoAxesCombined,
    Download,
    Home,
    Layers,
    LayoutDashboard,
    LogIn,
    Mail,
    Search,
    ShieldCheck,
    UserRound,
    type LucideIcon,
} from 'lucide-react';

import type { LinkPicker } from '@/types/navigation/shell';
import { deskLinks, isDeskLink } from './adminDeskLinks';
import { lecturerNavigationGroups } from './lecturerNavigation';
import { studentNavigationGroups } from './studentNavigation';

export type Destination = {
    label: string;
    href: string;
    picker?: LinkPicker;
};

export type NavigationGroup = {
    label: string;
    links: { label: string; href: string | undefined; Icon: LucideIcon; picker?: LinkPicker }[];
};

export function navigationGroups(
    signedIn: boolean,
    academicLinks: Destination[],
    home: string,
): NavigationGroup[] {
    const routes = document.body.dataset;
    const supplied = (path: string) => academicLinks.find(link => link.href === path)?.href;
    const registrarHome = supplied('/admin/placements');
    const lecturerHome = supplied('/lecturer/overview');
    const studentHome = supplied('/student/overview');
    const overviewHome = lecturerHome ?? home;
    const academic = academicLinks.filter(link => !isDeskLink(link.href));
    const grouped = new Set([
        '/calendar',
        '/student/check-in',
        '/student/downloads',
        '/student/overview',
        '/student/courses',
        '/student/assignments',
        '/student/exams',
        '/student/results',
        '/admin/qa',
        '/admin/settings/notifications',
        '/community/notification-settings',
        '/lecturer/overview',
        '/lecturer/courses',
        '/lecturer/classroom',
        '/lecturer/attendance',
        '/lecturer/gradebook',
    ]);
    if (signedIn && lecturerHome) {
        return lecturerNavigationGroups(
            lecturerHome,
            supplied('/lecturer/courses'),
            academicLinks.find(link => link.href === '/lecturer/assignments'),
            academicLinks.find(link => link.href === '/lecturer/cbt'),
            academicLinks.find(link => link.href === '/lecturer/classroom'),
            academicLinks.find(link => link.href === '/lecturer/attendance'),
            academicLinks.find(link => link.href === '/lecturer/gradebook'),
            supplied('/calendar'),
            routes.reports,
            supplied('/community/notification-settings'),
        );
    }

    if (signedIn && studentHome) {
        return studentNavigationGroups(
            studentHome,
            supplied('/student/courses'),
            supplied('/student/check-in'),
            supplied('/student/downloads'),
            supplied('/student/assignments'),
            supplied('/student/exams'),
            supplied('/student/results'),
            routes.inbox,
            supplied('/calendar'),
            supplied('/community/notification-settings'),
        );
    }

    const groups = signedIn
        ? [
              {
                  label: 'Overview',
                  links: home === registrarHome ? [] : [{ label: 'Dashboard', href: overviewHome, Icon: LayoutDashboard }],
              },
              {
                  label: 'Learning',
                  links: [
                      { label: 'My courses', href: supplied('/lecturer/courses') ?? routes.courses, Icon: BookOpen },
                      { label: 'Search courses', href: routes.search, Icon: Search },
                      { label: 'Check in', href: supplied('/student/check-in'), Icon: LogIn },
                      { label: 'Downloads', href: supplied('/student/downloads'), Icon: Download },
                  ],
              },
              {
                  label: 'Academic',
                  links: [
                      ...academic
                          .filter(link => !grouped.has(link.href))
                          .map(link => ({
                              ...link,
                              Icon: ['/academics', '/admin/structure'].includes(link.href) ? Building2 : Layers,
                          })),
                      ...deskLinks(academicLinks, 'Academic'),
                  ],
              },
              {
                  label: 'Content',
                  links: deskLinks(academicLinks, 'Content'),
              },
              {
                  label: 'Assessment',
                  links: deskLinks(academicLinks, 'Assessment'),
              },
              {
                  label: 'Engagement',
                  links: [
                      { label: 'Inbox', href: routes.inbox, Icon: Mail },
                      ...deskLinks(academicLinks, 'Engagement'),
                      ...(supplied('/calendar')
                          ? [{ label: 'Calendar', href: supplied('/calendar'), Icon: CalendarDays }]
                          : []),
                      { label: 'Reports', href: routes.reports, Icon: ChartNoAxesCombined },
                  ],
              },
              {
                  label: 'System',
                  links: [
                      { label: 'QA and compliance', href: supplied('/admin/qa'), Icon: ShieldCheck },
                      ...deskLinks(academicLinks, 'System'),
                  ],
              },
              {
                  label: 'Personal',
                  links: [
                      {
                          label: 'Notification settings',
                          href:
                              supplied('/admin/settings/notifications')
                              ?? supplied('/community/notification-settings'),
                          Icon: Bell,
                      },
                      { label: 'Profile', href: routes.profile, Icon: UserRound },
                  ],
              },
          ]
        : [
              {
                  label: 'Portal',
                  links: [
                      { label: 'Portal home', href: '/portal', Icon: Home },
                      { label: 'Sign in', href: '/login', Icon: LogIn },
                  ],
              },
          ];

    return groups.filter(group => group.links.length > 0);
}