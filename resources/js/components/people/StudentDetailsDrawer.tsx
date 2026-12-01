import { Link } from '@inertiajs/react';
import { Button, buttonVariants } from '@/components/ui/button';
import { RegistryPanel } from '@/components/academics/RegistryPanel';
import { Drawer } from '@/components/ui/overlays/DialogDrawer';
import { InitialsAvatar } from './PersonAvatar';
import { statusLabel } from './labels';
import type { StudentDrawerRecord } from './types';

function DrawerField({ label, value }: {
    label: string;
    value: string;
}) {
    return (
        <div>
            <span className="label">{label}</span>
            <p className="text-[13px] text-ink-800">{value}</p>
        </div>
    );
}

function LearningHistory({ record }: {
    record: StudentDrawerRecord;
}) {
    return (
        <RegistryPanel title="Learning history" subtitle="Enrolment and performance retained across sessions">
            {record.records.length ? (
                <ul className="divide-y divide-ink-100">
                    {record.records.map((entry) => (
                        <li key={entry.id} className="flex items-center justify-between gap-3 py-2.5">
                            <span className="text-[13px] text-ink-600">
                                {[entry.external_offering_id, entry.title].filter(Boolean).join(' · ')}
                            </span>
                            {entry.result ? (
                                <span className="text-[13px] font-medium text-ink-800">
                                    {entry.result.total_percent}%
                                </span>
                            ) : (
                                <span className="text-[13px] text-ink-500">No released result</span>
                            )}
                        </li>
                    ))}
                </ul>
            ) : (
                <p>No registrations received.</p>
            )}
        </RegistryPanel>
    );
}

/** The read-only student record drawer: profile fields and the learning history of published results. */
export function StudentDetailsDrawer({ record, close }: {
    record: StudentDrawerRecord;
    close: () => void;
}) {
    const current = record.sessions[0];
    const student = record.student;

    return (
        <Drawer
            title={student.source_name}
            subtitle={student.matric_number}
            subtitleClassName="font-mono text-[12px] text-ink-500"
            leading={<InitialsAvatar name={student.source_name} large />}
            close={close}
            wrapTabFocus
            footer={(
                <>
                    <Button type="button" variant="outline" onClick={close}>
                        Close
                    </Button>
                    <Link className={buttonVariants()} href={student.history_href}>
                        Open full record
                    </Link>
                </>
            )}
        >
            <div className="grid grid-cols-2 gap-3">
                <DrawerField label="Programme" value={current?.programme ?? 'No session yet'} />
                <DrawerField label="Level" value={current?.level ?? 'Unplaced'} />
                <DrawerField label="Email" value={student.source_email ?? 'Not recorded'} />
                <DrawerField label="Status" value={student.status ? statusLabel(student.status) : 'Not recorded'} />
            </div>
            <LearningHistory record={record} />
        </Drawer>
    );
}
