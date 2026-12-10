import {
    BookOpen,
    CalendarCheck,
    CalendarDays,
    ChartNoAxesCombined,
    ClipboardList,
    FileText,
    Layers,
    Library,
    MessageSquare,
    Settings,
    Timer,
    Video,
    type LucideIcon,
} from 'lucide-react';

import type { Destination } from './navigationGroups';

/** Registrar desks grouped into the rail sections the prototype shell organises them by. */
const deskSections: Record<string, string> = {
    '/admin/academic-core': 'Academic',
    '/admin/curriculum': 'Academic',
    '/admin/delivery': 'Academic',
    '/admin/courses': 'Academic',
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
    '/admin/courses': Library,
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

export function deskLinks(links: Destination[], section: string) {
    return links
        .filter(link => deskSections[link.href] === section)
        .map(link => ({ ...link, Icon: deskIcons[link.href] }));
}

/** A desk belongs to its own rail section, so it never lands in the general academic list. */
export function isDeskLink(href: string): boolean {
    return href in deskSections;
}
