import { useState } from 'react';
import { Action } from '@/components/ui/controls/Action';
import { Note } from '@/components/ui/feedback/Note';
import { AllowListGroupEditor } from './AllowListGroupEditor';
import { MAX_TYPES } from './uploadRules';
import type { DraftGroup, UploadGroupRow } from './uploadAllowList';

/**
 * The unsaved half of the allow-list: it holds the draft until it is posted while the panel keeps
 * showing the committed record. Empty arrays are sent on purpose, so a group can admit nothing.
 */
export function AllowListEditor({
    groups,
    saving,
    cancel,
    save,
}: {
    groups: UploadGroupRow[];
    saving: boolean;
    cancel: () => void;
    save: (draft: DraftGroup[]) => void;
}) {
    const [draft, setDraft] = useState<DraftGroup[]>(() =>
        groups.map((row) => ({ group: row.group, extensions: [...row.extensions] })),
    );

    function extensionsOf(group: string): string[] {
        return draft.find((row) => row.group === group)?.extensions ?? [];
    }

    function write(group: string, extensions: string[]) {
        setDraft((previous) => previous.map((row) => (row.group === group ? { ...row, extensions } : row)));
    }

    function add(group: string, value: string) {
        const extension = value.trim().toLowerCase();
        const current = extensionsOf(group);

        if (extension === '' || current.includes(extension) || current.length >= MAX_TYPES) {
            return;
        }

        write(group, [...current, extension]);
    }

    function remove(group: string, value: string) {
        write(group, extensionsOf(group).filter((extension) => extension !== value));
    }

    return (
        <div className="space-y-3">
            <Note tone="sky">
                A type is stored only while the library can validate it. Anything else is refused on save and named in
                the message below; an upload the library refuses is recorded as a security event.
            </Note>
            {groups.map((row) => (
                <AllowListGroupEditor
                    key={row.group}
                    row={row}
                    extensions={extensionsOf(row.group)}
                    add={add}
                    remove={remove}
                />
            ))}
            <div className="flex flex-wrap items-center justify-end gap-2">
                <span aria-live="polite" className="text-[12px] text-ink-500">
                    {saving ? 'Saving the allow-list…' : `${draft.length} groups ready to save`}
                </span>
                <Action
                    size="sm"
                    variant="outline"
                    onClick={cancel}
                >
                    Cancel
                </Action>
                <Action
                    icon="check"
                    size="sm"
                    variant="primary"
                    disabled={saving}
                    onClick={() => save(draft)}
                >
                    Save allow-list
                </Action>
            </div>
        </div>
    );
}
