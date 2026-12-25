import { Drawer } from '@/components/assessments/Drawer';
import { needsReason } from '@/components/assessments/attendance/registerMarks';
import { Action } from '@/components/ui/controls/Action';
import { Note } from '@/components/ui/feedback/Note';
import { Card } from '@/components/ui/layout/Card';
import type { AttendanceRegisterRow } from '@/types/lecturer/attendance';
import { MarkRow } from './MarkRow';
import { useAttendanceRegister } from './useAttendanceRegister';

/** The desk's register drawer, kept on the desk so the register never navigates away. */
export function RegisterDrawer({ row, close }: { row: AttendanceRegisterRow; close: () => void }) {
    const register = useAttendanceRegister(row);
    const { data, initial, marks, reasons, errors, failed, busy } = register;

    return (
        <Drawer
            title={data?.session.title ?? row.title}
            subtitle={`${row.course} · ${row.date}, ${row.time}`}
            close={close}
        >
            {data === null ? (
                failed ? (
                    <div className="space-y-3" role="alert">
                        <p>The attendance register could not be loaded.</p>
                        <button type="button" className="btn btn-outline btn-sm" onClick={register.refresh}>
                            Retry
                        </button>
                    </div>
                ) : (
                    <p role="status">Loading register…</p>
                )
            ) : (
                <>
                    <Card
                        title="Register"
                        subtitle={`${data.participants.length} enrolled students`}
                        actions={
                            <>
                                <Action
                                    size="sm"
                                    variant="ghost"
                                    onClick={register.markAllPresent}
                                >
                                    All present
                                </Action>
                                <Action
                                    size="sm"
                                    variant="primary"
                                    disabled={busy}
                                    onClick={register.save}
                                >
                                    Save register
                                </Action>
                            </>
                        }
                    >
                        <div className="divide-y divide-ink-100">
                            {data.participants.map((learner) => (
                                <MarkRow
                                    key={learner.value}
                                    person={learner}
                                    value={marks[learner.value] ?? ''}
                                    correction={needsReason(initial, marks, learner.value)}
                                    reason={reasons[learner.value] ?? ''}
                                    error={errors[`marks.${learner.value}.reason`]}
                                    change={register.changeMark}
                                    explain={register.explainMark}
                                />
                            ))}
                        </div>
                    </Card>
                    {data.staff.length > 0 && (
                        <Card
                            title="Teaching staff"
                            subtitle={`${data.staff.length} allocated to this offering`}
                        >
                            <div className="divide-y divide-ink-100">
                                {data.staff.map((person) => (
                                    <MarkRow
                                        key={person.value}
                                        person={person}
                                        value={marks[person.value] ?? ''}
                                        correction={needsReason(initial, marks, person.value)}
                                        reason={reasons[person.value] ?? ''}
                                        error={errors[`marks.${person.value}.reason`]}
                                        change={register.changeMark}
                                        explain={register.explainMark}
                                    />
                                ))}
                            </div>
                        </Card>
                    )}
                    <Note tone="sky">
                        A student marked excused keeps the session in their history but it does not count
                        against their percentage. Late is not recorded by this attendance source.
                    </Note>
                    <div className="flex justify-end gap-2">
                        <Action onClick={close}>Close</Action>
                        <Action
                            variant="primary"
                            disabled={busy}
                            onClick={register.save}
                        >
                            {busy ? 'Saving…' : 'Save register'}
                        </Action>
                    </div>
                </>
            )}
        </Drawer>
    );
}
