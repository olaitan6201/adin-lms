import { Icon } from '@/components/icons/Icon';
import { Details } from '@/components/registry/Records';
import { Card } from '@/components/ui/layout/Card';
import type { StructureProps } from './liveRecords';

const healthTones = {
    complete: { classes: 'border-brand-200 bg-brand-50/60 text-brand-900', icon: 'check' },
    missing: { classes: 'border-amber-200 bg-amber-50/60 text-amber-900', icon: 'alert' },
    empty: { classes: 'border-ink-100 bg-ink-50 text-ink-700', icon: null },
};

type Check = {
    tone: keyof typeof healthTones;
    title: string;
    detail: string;
};

function departmentLeadership(covered: number, total: number): Check {
    if (total === 0) {
        return { tone: 'empty', title: 'No departments to check', detail: 'Add a department to review its head.' };
    }

    if (covered === total) {
        return { tone: 'complete', title: 'All departments have an assigned head', detail: `${covered} of ${total} departments covered` };
    }

    return {
        tone: 'missing',
        title: `${total - covered} departments lack an assigned head`,
        detail: `${covered} of ${total} departments covered`,
    };
}

function curriculumApproval(approved: number, total: number): Check {
    if (total === 0) {
        return { tone: 'empty', title: 'No programmes to check', detail: 'Add a programme to review its curriculum.' };
    }

    if (approved === total) {
        return { tone: 'complete', title: 'All programmes have an approved curriculum', detail: `${approved} of ${total} programmes covered` };
    }

    return {
        tone: 'missing',
        title: `${total - approved} programmes lack an approved curriculum`,
        detail: `${approved} of ${total} programmes covered`,
    };
}

function levelRange(labels: string[]): string {
    if (labels.length === 0) {
        return 'None defined';
    }

    const first = labels[0];
    const last = labels[labels.length - 1];

    return first === last ? first : `${first} to ${last}`;
}

function semestersPerSession(sessions: StructureProps['sessions'], semesters: StructureProps['semesters']): string {
    if (sessions.length === 0) {
        return 'No sessions recorded';
    }

    const counts = sessions.map(session => semesters.filter(semester => semester.session_id === session.id).length);
    const fewest = Math.min(...counts);
    const most = Math.max(...counts);

    return fewest === most ? String(most) : `${fewest} to ${most}`;
}

function HealthCheck({ tone, title, detail }: Check) {
    const style = healthTones[tone];

    return (
        <div className={`flex items-start gap-2.5 rounded-xl border p-3 ${style.classes}`}>
            {style.icon && <Icon name={style.icon} className="mt-0.5 size-4 shrink-0" />}
            <div>
                <p className="text-[13px] font-semibold">{title}</p>
                <p className="mt-0.5 text-xs">{detail}</p>
            </div>
        </div>
    );
}

type HealthRecords = Pick<StructureProps, 'departments' | 'programmes' | 'levels' | 'sessions' | 'semesters' | 'health'>;

export function StructureHealthSummary({ records }: { records: HealthRecords }) {
    const leadership = departmentLeadership(
        records.health.departments_with_active_hod,
        records.departments.length,
    );
    const curricula = curriculumApproval(
        records.health.programmes_with_approved_curriculum,
        records.programmes.length,
    );

    return (
        <Card title="Structure health" subtitle="Checks run on the current structure">
            <div className="space-y-3">
                <HealthCheck
                    tone={leadership.tone}
                    title={leadership.title}
                    detail={leadership.detail}
                />
                <HealthCheck
                    tone={curricula.tone}
                    title={curricula.title}
                    detail={curricula.detail}
                />
                <div className="rounded-xl border border-ink-100 p-3.5">
                    <Details
                        entries={[
                            ['Levels defined', levelRange(records.levels.map(level => level.label))],
                            ['Semesters per session', semestersPerSession(records.sessions, records.semesters)],
                            ['Oversight scope rule', 'Dean = faculty, HoD = department'],
                        ]}
                    />
                </div>
            </div>
        </Card>
    );
}
