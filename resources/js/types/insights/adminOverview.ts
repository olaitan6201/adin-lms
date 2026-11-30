type Metric = { label: string; value: number; color: string };
type Series = { labels: string[]; periods: string[]; values: number[] };

export type AdminOverviewTile = {
    label: string;
    value: string | null;
    delta: string | null;
    deltaLabel: string;
    icon: string;
    spark: { color: string; values: number[] };
};

export type AdminOverviewData = {
    description: string;
    tiles: AdminOverviewTile[];
    enrolment: Series & { session: string; subtitle: string };
    service: {
        subtitle: string;
        metrics: { label: string; value: string; target: string; state: 'good' | 'warn' | 'unknown' }[];
        backup: { title: string; note: string } | null;
    };
    approvals: {
        id: string;
        title: string;
        status: string;
        level: 'high' | 'normal';
        requestedBy: string;
        waiting: string;
        href: string;
    }[];
    examinations: {
        available: boolean;
        bank: Metric[];
        exams: { id: string; title: string; meta: string; status: string }[];
        subtitle: string;
    };
    delivery: Series & { subtitle: string; live: number };
    participation: { metrics: (Metric & { id: string })[]; summary: string; note: string | null };
    activity: { id: string; who: string; action: string; when: string }[];
    links: {
        reports: string | null;
        offerings: string | null;
        structure: string | null;
    };
};
