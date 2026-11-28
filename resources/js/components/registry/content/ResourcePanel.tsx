import { Field } from '@/components/registry/Desk';
import { Card } from '@/components/ui/layout/Card';
import { ResourceHistory } from './ResourceHistory';
import { PanelForm } from '@/components/registry/DeskPanel';
import type { LibraryResource } from '@/types/registry/content';

export function ResourcePanel({
    file,
    manuscriptV1,
    attachedWeek,
    versionHistory,
    resourceAuthor,
    restore,
    saveAccess,
    close,
}: {
    file: LibraryResource;
    manuscriptV1?: string;
    attachedWeek: string | undefined;
    versionHistory: {
        date: string;
        size: string;
    }[];
    resourceAuthor: string;
    restore: (version: number) => void;
    saveAccess: (data: FormData) => void;
    close: () => void;
}) {
    return (
        <PanelForm
            close={close}
            panel={{
                title: file.name,
                subtitle: `${file.type} · ${file.size}${attachedWeek ? ` · attached to ${attachedWeek}` : ''}`,
                submit: 'Save',
                save: saveAccess,
                body: (
                    <>
                        <ResourceHistory {...{ file, manuscriptV1, versionHistory, resourceAuthor, restore }} />
                        <Card title="Access and downloads">
                            <div className="space-y-3">
                                <Field label="Visible from" type="date" value={file.from} />
                                <Field label="Visible until" type="date" value={file.until} />
                                <label className="flex items-start gap-2.5 rounded-lg border border-ink-100 p-3">
                                    <input
                                        type="checkbox"
                                        className="mt-0.5 h-4 w-4 rounded border-ink-300 text-brand-600"
                                        name="download"
                                        defaultChecked={file.download}
                                    />
                                    <span className="text-[13px] text-ink-700">Allow download on mobile and desktop</span>
                                </label>
                                <label className="flex items-start gap-2.5 rounded-lg border border-ink-100 p-3">
                                    <input
                                        type="checkbox"
                                        className="mt-0.5 h-4 w-4 rounded border-ink-300 text-brand-600"
                                        name="source"
                                        defaultChecked={file.source}
                                    />
                                    <span className="text-[13px] text-ink-700">
                                        Allow download of the source file, not only the reader view
                                    </span>
                                </label>
                            </div>
                        </Card>
                    </>
                ),
            }}
        />
    );
}
