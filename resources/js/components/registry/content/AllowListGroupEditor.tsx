import { useState, type KeyboardEvent } from 'react';
import { Icon } from '@/components/icons/Icon';
import { Action } from '@/components/ui/controls/Action';
import { MAX_TYPES } from './uploadRules';
import type { UploadGroupRow } from './uploadAllowList';

type Props = {
    row: UploadGroupRow;
    extensions: string[];
    add: (group: string, value: string) => void;
    remove: (group: string, value: string) => void;
};

/** One group's unsaved type list: chips that remove, a field that adds, and no server call until save. */
export function AllowListGroupEditor({ row, extensions, add, remove }: Props) {
    const [typed, setTyped] = useState('');
    const linksOnly = row.checks.some((check) => check.mode === 'link-scheme');

    function addTyped() {
        add(row.group, typed);
        setTyped('');
    }

    function submitTyped(event: KeyboardEvent<HTMLInputElement>) {
        if (event.key !== 'Enter') {
            return;
        }

        event.preventDefault();
        addTyped();
    }

    return (
        <fieldset className="rounded-lg border border-ink-100 p-3">
            <div className="flex flex-wrap items-center justify-between gap-2">
                <span className="text-[13px] font-medium text-ink-800">{row.label}</span>
                <span className="text-[11.5px] text-ink-400 tnum">
                    {extensions.length} of {MAX_TYPES} types
                </span>
            </div>
            {linksOnly ? (
                <p className="mt-2 text-[12px] text-ink-500">
                    Links and embeds carry no file type, so nothing is admitted here: the server checks the scheme instead.
                </p>
            ) : (
                <>
                    <div className="mt-2 flex flex-wrap gap-1.5">
                        {extensions.map((extension) => (
                            <span
                                className="badge flex items-center gap-1 bg-ink-50 text-ink-700 ring-1 ring-inset ring-ink-200"
                                key={extension}
                            >
                                <span className="font-mono text-[11.5px]">{extension.toUpperCase()}</span>
                                <button
                                    aria-label={`Remove ${extension} from ${row.label}`}
                                    className="text-ink-400 hover:text-rose-600 focus-visible:text-rose-600"
                                    type="button"
                                    onClick={() => remove(row.group, extension)}
                                >
                                    <Icon name="close" className="size-3" />
                                </button>
                            </span>
                        ))}
                        {extensions.length === 0 && (
                            <span className="text-[12px] text-ink-500">
                                Nothing admitted — a lecturer cannot attach a file to this group.
                            </span>
                        )}
                    </div>
                    <div className="mt-3 flex flex-wrap items-end gap-2">
                        <label className="block">
                            <span className="label">Add a type</span>
                            <input
                                aria-describedby={`${row.group}-type`}
                                className="input w-32"
                                id={`${row.group}-type`}
                                value={typed}
                                onChange={(event) => setTyped(event.target.value)}
                                onKeyDown={submitTyped}
                            />
                        </label>
                        <Action
                            icon="plus"
                            size="sm"
                            variant="outline"
                            onClick={addTyped}
                        >
                            Add to {row.label}
                        </Action>
                    </div>
                </>
            )}
        </fieldset>
    );
}
