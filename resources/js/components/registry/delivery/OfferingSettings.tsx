import { ReusableStructure } from './ReusableStructure';
import type { FixtureStructure, Offering } from '@/types/registry/delivery';
import { Field } from '@/components/registry/Desk';
import { status } from '@/components/registry/Records';
import { Action } from '@/components/ui/controls/Action';
import { Card } from '@/components/ui/layout/Card';
export function OfferingSettings({
    offering,
    staff,
    previousSessions,
    structureSources,
    unpublish,
}: {
    offering: Offering;
    staff: {
        role: string;
        name: string;
    }[];
    previousSessions: string[];
    structureSources: FixtureStructure[];
    unpublish: (record: Offering) => void;
}) {
    return (
        <>
            <Card title="Instructor allocation">
                <div className="space-y-3">
                    <Field
                        label="Lead instructor"
                        value={offering.instructor}
                        options={
                            offering.instructor === 'Unassigned'
                                ? [
                                      'Unassigned',
                                      ...staff
                                          .filter((member) => member.role === 'Lecturer')
                                          .map((member) => member.name),
                                  ]
                                : [offering.instructor, 'Unassigned']
                        }
                    />
                    <Field label="Teaching assistants" value={offering.assistants} options={['2 assigned', 'None']} />
                    <Field
                        label="Access scope"
                        value={offering.scope}
                        options={['Assigned class only', 'Whole course']}
                    />
                </div>
            </Card>
            <ReusableStructure {...{ offering, previousSessions, structureSources }} />
            <Card title="Publication">
                <div className="space-y-2">
                    <div className="flex items-center justify-between gap-3 rounded-lg bg-ink-50 p-3">
                        <span className="text-[13px] text-ink-700">Approved by HoD</span>
                        {status(offering.state === 'draft' ? 'Pending' : 'Done')}
                    </div>
                    <div className="flex items-center justify-between gap-3 rounded-lg bg-ink-50 p-3">
                        <span className="text-[13px] text-ink-700">Instructor allocated</span>
                        {status(offering.instructor === 'Unassigned' ? 'Pending' : 'Done')}
                    </div>
                    <div className="flex items-center justify-between gap-3 rounded-lg bg-ink-50 p-3">
                        <span className="text-[13px] text-ink-700">Roster consumed</span>
                        {status(`${offering.students} enrolled`, 'emerald')}
                    </div>
                    <div className="flex items-center justify-between gap-3 rounded-lg bg-ink-50 p-3">
                        <span className="text-[13px] text-ink-700">Published to students</span>
                        {status(
                            offering.state === 'published' ? 'Live' : 'Not live',
                            offering.state === 'published' ? 'emerald' : 'slate',
                        )}
                    </div>
                </div>
            </Card>
            {offering.state === 'published' && (
                <Card
                    title="Unpublish this offering"
                    subtitle="Withdraws the course from students who are not yet enrolled"
                >
                    <p className="text-[13px] leading-relaxed text-ink-600">
                        Unpublishing keeps the existing registrations, submissions and results. Students already
                        enrolled keep access to the material they have been given, and the offering returns to the
                        approved state rather than to draft.
                    </p>
                    <div className="mt-3 flex flex-wrap items-center gap-2">
                        <Action size="sm" variant="danger" onClick={() => unpublish(offering)}>
                            Unpublish {offering.code}
                        </Action>
                        <span className="text-[12px] text-ink-500">
                            Requires an authorised officer and is written to the audit log.
                        </span>
                    </div>
                </Card>
            )}
        </>
    );
}
