import type { LecturerGradebookComponentPreset } from '@/types/lecturer/gradebook';

export type SetupDraft = {
    enabled: boolean;
    weight: string;
};

export type SetupDrafts = Record<string, SetupDraft>;

export type SetupComponentPayload = {
    key: string;
    weight: string;
};

/** The prototype's five cards start enabled at the institutional defaults. */
export function initialDrafts(components: LecturerGradebookComponentPreset[]): SetupDrafts {
    return Object.fromEntries(components.map((component) => [component.key, {
        enabled: true,
        weight: component.weight,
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

    for (const [, draft] of enabled) {
        const weight = Number.parseFloat(draft.weight);
        if (!Number.isFinite(weight) || weight <= 0) {
            problems.push('Every enabled component needs a positive percentage.');
        }
    }

    if (Math.abs(draftTotal(drafts) - 100) > 1e-9) {
        problems.push('Component percentages must total exactly 100%.');
    }

    return [...new Set(problems)];
}

/** The activation payload: one percentage per enabled component, and nothing about its records. */
export function setupPayload(
    components: LecturerGradebookComponentPreset[],
    drafts: SetupDrafts,
): { components: SetupComponentPayload[] } {
    return {
        components: components
            .filter((component) => drafts[component.key]?.enabled)
            .map((component) => ({ key: component.key, weight: drafts[component.key].weight })),
    };
}
