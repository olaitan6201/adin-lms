import type { CurriculumVersion } from './academicCoreTypes';
import type { VersionFilterState } from './VersionFilters';

export function matchesVersionFilters(entry: CurriculumVersion, filters: VersionFilterState): boolean {
    if (filters.programme !== '' && entry.code !== filters.programme) {
        return false;
    }

    if (filters.specialisation !== '' && entry.pathway_code !== filters.specialisation) {
        return false;
    }

    if (filters.level !== '' && !entry.levels.includes(filters.level)) {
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

export function versionLevels(curricula: CurriculumVersion[]): string[] {
    return Array.from(new Set(curricula.flatMap((entry) => entry.levels)))
        .sort((left, right) => left.localeCompare(right));
}
