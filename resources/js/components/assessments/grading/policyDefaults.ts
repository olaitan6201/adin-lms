import type { PolicyItem } from './PolicyItemFields';

export type PolicyBoundary = {
    clientKey?: string;
    minimum: string;
    grade: string;
    points?: string;
};

export type PolicyDefinition = {
    rounding: string;
    boundaries: PolicyBoundary[];
    items: PolicyItem[];
    sets?: PolicySetBands[];
};

export type PolicySetBands = {
    id: string;
    code: string;
    label: string;
    version: number | null;
    bands: { grade: string; minimum: string; points: string | null }[];
};

let nextItemKey = 0;

export const emptyItem = (): PolicyItem => ({
    clientKey: `new-${++nextItemKey}`,
    title: '',
    kind: 'assignment',
    maximum: '',
    weight: '100',
    rubric: '',
    criteria: [],
});

export const emptyBoundary = (): PolicyBoundary => ({
    clientKey: crypto.randomUUID(),
    minimum: '',
    grade: '',
    points: '',
});

export const withClientKeys = <Row extends { clientKey?: string }>(rows: Row[]): Row[] =>
    rows.map((row) => (row.clientKey === undefined ? { ...row, clientKey: crypto.randomUUID() } : row));

export const hydratePolicy = (policy: PolicyDefinition): PolicyDefinition => ({
    ...policy,
    boundaries: withClientKeys(policy.boundaries),
    items: policy.items.map((item) => ({
        ...item,
        criteria: withClientKeys(item.criteria).map((criterion) => ({
            ...criterion,
            levels: withClientKeys(criterion.levels),
        })),
    })),
});

export const emptyPolicy = (): PolicyDefinition => ({
    rounding: 'half_up',
    boundaries: [{ ...emptyBoundary(), minimum: '0' }],
    items: [emptyItem()],
});
