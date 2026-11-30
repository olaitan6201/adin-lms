import { useState } from 'react';
import { router, usePage } from '@inertiajs/react';
import { Action } from '@/components/ui/controls/Action';
import { Badge } from '@/components/ui/data-display/Badge';
import { Card } from '@/components/ui/layout/Card';
import { Note } from '@/components/ui/feedback/Note';
import { Table } from '@/components/ui/data-display/Table';
import { AcceptedTypes, ValidationChecks } from './AllowListCells';
import { AllowListEditor } from './AllowListEditor';
import { ALLOW_LIST_HEAD, AllowListFallback } from './AllowListFallback';
import { UploadRejections } from './UploadRejections';
import { allowListErrors, saveBody } from './uploadRules';
import type { DraftGroup, UploadAllowListState } from './uploadAllowList';

/** The committed half of the allow-list: it renders what the institution stores and opens the editor. */
export function UploadAllowListPanel({ state }: { state: UploadAllowListState }) {
    const page = usePage();
    const [editing, setEditing] = useState(false);
    const [saving, setSaving] = useState(false);
    const payload = state.payload;

    function save(draft: DraftGroup[]) {
        setSaving(true);
        router.post(state.endpoint, saveBody(draft), {
            preserveScroll: true,
            onFinish: () => {
                setSaving(false);
                setEditing(false);
                state.reload();
            },
        });
    }

    if (payload === null) {
        return <AllowListFallback state={state} />;
    }

    const receipt = String(page.props.content_receipt ?? '');
    const errors = allowListErrors(page.props.errors, payload.groups);

    return (
        <Card
            {...ALLOW_LIST_HEAD}
            actions={
                <>
                    <Badge>{`Limit ${payload.sizeLimitMib} MiB`}</Badge>
                    <Action
                        aria-expanded={editing}
                        icon="settings"
                        size="sm"
                        variant="outline"
                        onClick={() => setEditing((previous) => !previous)}
                    >
                        {editing ? 'Close editor' : 'Edit allow-list'}
                    </Action>
                </>
            }
        >
            {receipt !== '' && (
                <p className="mb-3 rounded-lg bg-brand-50 px-3 py-2 text-[13px] text-brand-800" role="status">
                    {receipt}
                </p>
            )}
            {errors.length > 0 && (
                <Note className="mb-3" role="alert" tone="amber">
                    <span className="block font-medium">The allow-list was not saved.</span>
                    {errors.map((error) => (
                        <span className="block" key={error}>
                            {error}
                        </span>
                    ))}
                </Note>
            )}
            {editing ? (
                <AllowListEditor
                    groups={payload.groups}
                    saving={saving}
                    cancel={() => setEditing(false)}
                    save={save}
                />
            ) : (
                <Table
                    caption="Institution upload allow-list"
                    columns={['Group', 'Accepted types', 'Validation']}
                    empty="The institution has not admitted any upload group."
                    rowKeys={payload.groups.map((row) => row.group)}
                    scrollLabel="Upload allow-list"
                    rows={payload.groups.map((row) => [
                        <span key="label" className="text-[13px] font-medium text-ink-800">
                            {row.label}
                        </span>,
                        <AcceptedTypes key="types" row={row} />,
                        <ValidationChecks key="checks" row={row} />,
                    ])}
                />
            )}
            <p className="mt-3 text-[12px] leading-relaxed text-ink-500">
                A file outside the allow-list is rejected before it is written to storage, and the rejection is recorded
                as a security event. Executable types are never accepted, and one material file stops at{' '}
                {payload.sizeLimitMib} MiB.
            </p>
            <UploadRejections rejections={payload.rejections} />
        </Card>
    );
}
