import { Field } from '@/components/registry/Desk';
import { Card } from '@/components/ui/layout/Card';
import type { LibraryModule, ContentSummary } from '@/types/registry/content';

export function ModuleFields({
    module,
    contentSummary,
    contents,
}: {
    module?: LibraryModule;
    contentSummary: ContentSummary;
    contents: string[];
}) {
    const isManuscript = module?.id === contentSummary.manuscriptModule;

    return (
        <>
            <Card title="Module definition">
                <div className="space-y-3">
                    <Field label="Topic title" required value={module?.title} />
                    <Field label="Objectives" type="textarea" value={module?.objectives} />
                    <Field label="Estimated study time" value={module?.time} />
                </div>
            </Card>
            {isManuscript && (
                <Card title="Contents" subtitle="Nine items in publication order">
                    <ul className="divide-y divide-ink-100">
                        {contents.map((item, index) => (
                            <li key={item} className="flex items-center gap-3 py-2.5">
                                <span className="flex h-6 w-6 shrink-0 items-center justify-center rounded-md bg-ink-50 font-mono text-[10px] text-ink-500">
                                    {index + 1}
                                </span>
                                <span className="min-w-0 flex-1 truncate text-[13px] text-ink-700">{item}</span>
                                <span className="text-[11px] text-ink-400">Published</span>
                            </li>
                        ))}
                    </ul>
                </Card>
            )}
        </>
    );
}
