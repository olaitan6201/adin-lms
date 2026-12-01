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

export function openTarget(workspace: string, course: string, curriculum?: string): string {
    const query = new URLSearchParams({ section: 'catalogue', course });
    if (curriculum) {
        query.set('curriculum', curriculum);
    }

    return `${workspace}?${query}`;
}
