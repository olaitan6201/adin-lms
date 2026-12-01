import type { CurriculumVersion } from './academicCoreTypes';
import type { VersionFilterState } from './VersionFilters';

export function matchesVersionFilters(entry: CurriculumVersion, filters: VersionFilterState): boolean {
    const term = filters.q.trim().toLowerCase();
    const haystack = `${entry.programme} ${entry.pathway} ${entry.code} ${entry.pathway_code}`.toLowerCase();

    if (term !== '' && !haystack.includes(term)) {
        return false;
    }

    if (filters.programme !== '' && entry.code !== filters.programme) {
        return false;
    }

    if (filters.status !== '' && entry.status !== filters.status) {
        return false;
    }

    if (filters.assignments === 'assigned' && entry.level === 'Not assigned') {
        return false;
    }

    if (filters.assignments === 'unassigned' && entry.level !== 'Not assigned') {
        return false;
    }

    return true;
}

export function versionProgrammes(curricula: CurriculumVersion[]): { code: string; name: string }[] {
    return Array.from(
        new Map(curricula.map((entry) => [entry.code, { code: entry.code, name: entry.programme }])).values(),
    ).sort((left, right) => left.name.localeCompare(right.name));
}
