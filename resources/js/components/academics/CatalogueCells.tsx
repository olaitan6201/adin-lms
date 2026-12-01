import { Badge } from '@/components/ui/data-display/Badge';
import { statusLabel, type AcademicStatus, type CatalogueCourse } from './academicCoreTypes';

const stateTones: Record<AcademicStatus, string> = {
    draft: 'amber',
    reviewed: 'sky',
    approved: 'emerald',
};

export function placement(entry: CatalogueCourse): string {
    if (entry.level === null) {
        return 'Not placed';
    }

    return entry.semester === null ? `L${entry.level}` : `L${entry.level} S${entry.semester}`;
}

export function requirementBadge(entry: CatalogueCourse) {
    if (entry.requirement === null) {
        return <span className="text-[13px] text-ink-400">Not placed</span>;
    }

    return (
        <Badge tone={entry.requirement === 'core' ? 'emerald' : 'slate'}>
            {entry.requirement === 'core' ? 'Compulsory' : 'Elective'}
        </Badge>
    );
}

export function stateBadge(entry: CatalogueCourse) {
    if (entry.state === null) {
        return <Badge tone="slate">Not placed</Badge>;
    }

    return <Badge tone={stateTones[entry.state]}>{statusLabel[entry.state]}</Badge>;
}

/** Points the catalogue URL at one course drawer, or at the plain register when the id is null. */
export function drawerTarget(url: string, course: string | null): string {
    const [path, query = ''] = url.split('?');
    const params = new URLSearchParams(query);
    if (course === null) {
        params.delete('course');
    } else {
        params.set('course', course);
    }

    const search = params.toString();

    return search === '' ? path : `${path}?${search}`;
}
