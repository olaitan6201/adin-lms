import { Form } from '@inertiajs/react';
import { FormFeedback } from '@/components/forms/FormFeedback';
import { RecordField } from '@/components/academics/RecordField';
import type { Field } from '@/components/academics/RecordForm';
import { Action } from '@/components/ui/controls/Action';
import { Drawer } from '@/components/ui/overlays/DialogDrawer';
import { Note } from '@/components/ui/feedback/Note';
import { dayMonthYear, semesterWindowName } from './structureCalendar';
import type { Semester, Session } from './liveRecords';

function sessionFields(session: Session): { label: Field; dates: Field[] } {
    return {
        label: { name: 'label', label: 'Session label', initial: session.label },
        dates: [
            { name: 'starts_on', label: 'Resumption date', type: 'date', initial: session.starts_on },
            { name: 'ends_on', label: 'Session end', type: 'date', initial: session.ends_on },
        ],
    };
}

function orderedSemesters(semesters: Semester[]): Semester[] {
    return [...semesters].sort((left, right) => left.position - right.position);
}

export function SessionSettingsDrawer({ session, semesters, action, close, saved }: {
    session: Session;
    semesters: Semester[];
    action: string;
    close: () => void;
    saved: () => void;
}) {
    const windows = orderedSemesters(semesters);
    const fields = sessionFields(session);

    return (
        <Drawer
            title={`${session.label} session settings`}
            subtitle="Session label, resumption date and session end"
            close={close}
        >
            <Form
                action={`${action}/${session.id}`}
                method="patch"
                onSuccess={saved}
                className="space-y-4"
            >
                {({ errors, processing }) => (
                    <>
                        <FormFeedback errors={errors}>
                            <div className="space-y-4">
                                <RecordField
                                    field={fields.label}
                                    error={errors[fields.label.name]}
                                />
                                <div className="grid grid-cols-2 gap-3">
                                    {fields.dates.map(item => (
                                        <RecordField
                                            key={item.name}
                                            field={item}
                                            error={errors[item.name]}
                                        />
                                    ))}
                                </div>
                            </div>
                        </FormFeedback>
                        <section className="rounded-xl border border-ink-100 p-4">
                            <h3 className="text-[13px] font-semibold text-ink-800">Semester windows</h3>
                            {windows.length === 0 ? (
                                <p className="mt-3 text-[13px] text-ink-600">No semester windows recorded.</p>
                            ) : (
                                <ul className="mt-3 space-y-3">
                                    {windows.map(semester => (
                                        <li
                                            key={semester.id}
                                            className="flex items-center justify-between gap-3"
                                        >
                                            <span className="text-[13px] text-ink-600">
                                                {semesterWindowName(semester.position)}
                                            </span>
                                            <span className="text-[12.5px] font-medium text-ink-700">
                                                {`${dayMonthYear(semester.starts_on)} - ${dayMonthYear(semester.ends_on)}`}
                                            </span>
                                        </li>
                                    ))}
                                </ul>
                            )}
                        </section>
                        <Note>
                            Roster imports attach each learner to the session named in the feed row. The desk counts
                            imported students from the one session whose window holds today, and changing these dates
                            rewrites no imported record.
                        </Note>
                        <div className="flex justify-end gap-2">
                            <Action onClick={close} variant="outline">Cancel</Action>
                            <button className="btn btn-primary" type="submit" disabled={processing}>
                                Save changes
                            </button>
                        </div>
                    </>
                )}
            </Form>
        </Drawer>
    );
}
