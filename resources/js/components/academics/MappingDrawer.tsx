import { Action } from '@/components/ui/controls/Action';
import { Note } from '@/components/ui/feedback/Note';
import { Drawer } from '@/components/ui/overlays/DialogDrawer';
import type { Choice } from './RecordForm';
import { statusLabel, type AcademicCoreProps } from './academicCoreTypes';

type MappingDrawerProps = {
    curriculum: NonNullable<AcademicCoreProps['curriculum']>;
    workspace: string;
    close: () => void;
};

export function MappingDrawer({ curriculum, workspace, close }: MappingDrawerProps) {
    const query = new URLSearchParams({ curriculum: curriculum.id, section: 'mapping' });
    const framework = curriculum.framework_revision || 'not recorded';

    return (
        <Drawer
            title={`Outcome mapping for ${curriculum.name}`}
            subtitle={`${statusLabel[curriculum.status]} · framework ${framework}`}
            close={close}
            footer={
                <>
                    <Action
                        onClick={close}
                        variant="outline"
                    >
                        Close
                    </Action>
                    <Action
                        href={`${workspace}?${query}`}
                        variant="primary"
                    >
                        Open mapping register
                    </Action>
                </>
            }
        >
            <section className="card">
                <div className="card-head">
                    <h3 className="card-title">Programme outcomes</h3>
                </div>
                <div className="p-5">
                    <ProgrammeOutcomes outcomes={curriculum.programmeOutcomes} />
                </div>
            </section>
            <Note tone="emerald">
                Mapping changes are recorded against this curriculum version. An approved version is locked and
                keeps the mappings it was approved with.
            </Note>
        </Drawer>
    );
}

function ProgrammeOutcomes({ outcomes }: { outcomes: Choice[] }) {
    if (outcomes.length === 0) {
        return <p className="text-[13px] text-ink-500">No programme outcomes have been recorded for this version.</p>;
    }

    return (
        <ul className="space-y-2">
            {outcomes.map((outcome, index) => (
                <li
                    key={outcome.id}
                    className="rounded-lg border border-ink-100 p-3 text-[13px] text-ink-600"
                >
                    <span className="font-semibold text-ink-800">{`PO${index + 1}`}</span>
                    {' '}
                    {outcome.name}
                </li>
            ))}
        </ul>
    );
}
