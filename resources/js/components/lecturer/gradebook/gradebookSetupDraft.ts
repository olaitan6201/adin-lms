import type { LecturerGradebookComponentPreset } from '@/types/lecturer/gradebook';

export type SetupRow = {
    title: string;
    maximum: string;
};

export type SetupDraft = {
    enabled: boolean;
    weight: string;
    rows: SetupRow[];
};

export type SetupDrafts = Record<string, SetupDraft>;

export type SetupItemPayload = {
    title: string;
    maximum: string;
};

export type SetupComponentPayload = {
    key: string;
    weight: string;
    items: SetupItemPayload[];
};

/** The prototype's five cards start enabled at the institutional defaults, one assignment each. */
export function initialDrafts(components: LecturerGradebookComponentPreset[]): SetupDrafts {
    return Object.fromEntries(components.map((component) => [component.key, {
        enabled: true,
        weight: component.weight,
        rows: component.key === 'assignment'
            ? [{ title: 'Assignment 1', maximum: component.weight }]
            : [],
    }]));
}

export function draftTotal(drafts: SetupDrafts): number {
    return Object.values(drafts).reduce(
        (total, draft) => draft.enabled ? total + (Number.parseFloat(draft.weight) || 0) : total,
        0,
    );
}

/** Every reason the setup cannot be saved, in the order the cards appear. */
export function setupProblems(drafts: SetupDrafts): string[] {
    const problems: string[] = [];
    const enabled = Object.entries(drafts).filter(([, draft]) => draft.enabled);
    if (enabled.length === 0) {
        problems.push('Enable at least one component.');
    }

    for (const [key, draft] of enabled) {
        const weight = Number.parseFloat(draft.weight);
        if (!Number.isFinite(weight) || weight <= 0) {
            problems.push('Every enabled component needs a positive percentage.');
        }

        if (key === 'assignment') {
            problems.push(...assignmentProblems(draft.rows));
        }
    }

    if (Math.abs(draftTotal(drafts) - 100) > 1e-9) {
        problems.push('Component percentages must total exactly 100%.');
    }

    return [...new Set(problems)];
}

function assignmentProblems(rows: SetupRow[]): string[] {
    const problems: string[] = [];
    if (rows.length === 0) {
        problems.push('Add at least one assignment.');
    }

    for (const row of rows) {
        if (row.title.trim() === '') {
            problems.push('Every assignment needs a title.');
        }

        const maximum = Number.parseFloat(row.maximum);
        if (!Number.isFinite(maximum) || maximum <= 0) {
            problems.push('Every assignment needs a positive maximum.');
        }
    }

    const titles = rows.map((row) => row.title.trim().toLowerCase());
    if (new Set(titles).size !== titles.length) {
        problems.push('Assignment titles must be distinct.');
    }

    return problems;
}

/** The activation payload: enabled components only, each with the items it aggregates. */
export function setupPayload(
    components: LecturerGradebookComponentPreset[],
    drafts: SetupDrafts,
): { components: SetupComponentPayload[] } {
    return {
        components: components
            .filter((component) => drafts[component.key]?.enabled)
            .map((component) => {
                const draft = drafts[component.key];
                const items = component.key === 'assignment'
                    ? draft.rows.map((row) => ({ title: row.title.trim(), maximum: row.maximum }))
                    : [{ title: component.title, maximum: draft.weight }];

                return {
                    key: component.key,
                    weight: draft.weight,
                    items,
                };
            }),
    };
}
