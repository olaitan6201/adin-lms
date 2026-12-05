import {
    Bell,
    BookOpen,
    Building2,
    CalendarCheck,
    CalendarDays,
    ChartNoAxesCombined,
    ClipboardList,
    Download,
    FileText,
    Home,
    Layers,
    LayoutDashboard,
    LogIn,
    Mail,
    MessageSquare,
    Search,
    Settings,
    ShieldCheck,
    Timer,
    UserRound,
    Video,
    type LucideIcon,
} from 'lucide-react';

import type { LinkPicker } from '@/types/navigation/shell';
import { lecturerNavigationGroups } from './lecturerNavigation';

export type Destination = {
    label: string;
    href: string;
    picker?: LinkPicker;
};

const deskSections: Record<string, string> = {
    '/admin/academic-core': 'Academic',
    '/admin/curriculum': 'Academic',
    '/admin/delivery': 'Academic',
    '/admin/content': 'Content',
    '/admin/classroom': 'Content',
    '/admin/assignments': 'Assessment',
    '/admin/cbt': 'Assessment',
    '/admin/gradebook': 'Assessment',
    '/admin/grade-boundaries': 'Assessment',
    '/admin/attendance': 'Assessment',
    '/admin/communication': 'Engagement',
    '/admin/calendar': 'Engagement',
    '/admin/reports': 'Engagement',
    '/operations': 'System',
};

const deskIcons: Record<string, LucideIcon> = {
    '/admin/academic-core': Layers,
    '/admin/curriculum': Layers,
    '/admin/delivery': BookOpen,
    '/admin/content': FileText,
    '/admin/classroom': Video,
    '/admin/assignments': ClipboardList,
    '/admin/cbt': Timer,
    '/admin/gradebook': ChartNoAxesCombined,
    '/admin/grade-boundaries': ChartNoAxesCombined,
    '/admin/attendance': CalendarCheck,
    '/admin/communication': MessageSquare,
    '/admin/calendar': CalendarDays,
    '/admin/reports': ChartNoAxesCombined,
    '/operations': Settings,
};

function deskLinks(links: Destination[], section: string) {
    return links
        .filter(link => deskSections[link.href] === section)
        .map(link => ({ ...link, Icon: deskIcons[link.href] }));
}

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
    const overviewHome = lecturerHome ?? home;
    const academic = academicLinks.filter(link => !(link.href in deskSections));
    const grouped = new Set([
        '/calendar',
        '/student/check-in',
        '/student/downloads',
        '/admin/qa',
        '/admin/settings/notifications',
        '/community/notification-settings',
        '/examinations-office',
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
                  links: [
                      { label: 'Examinations office', href: supplied('/examinations-office'), Icon: ClipboardList },
                      ...deskLinks(academicLinks, 'Assessment'),
                  ],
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