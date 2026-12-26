import type { ReactNode } from 'react';
import { Tabs } from 'radix-ui';
import { Card } from '@/components/ui/layout/Card';
import { PageHeader } from '@/components/ui/layout/PageHeader';
export { Field } from './RegistryField';

export { useDesk, type Desk, type Panel } from './DeskPanel';
export type Tab = [string, number?];

interface RegisterProps {
    eyebrow: string;
    title: string;
    description: string;
    actions: ReactNode;
    tabs?: Tab[];
    active?: number;
    select?: (index: number) => void;
    children: ReactNode;
    overlay: ReactNode;
}

type RegisterTabsProps = {
    tabs: Tab[];
    title: string;
};

function RegisterTabs({ tabs, title }: RegisterTabsProps) {
    return (
        <Card bodyClassName="p-0">
            <div data-scroll className="overflow-x-auto border-b border-ink-100">
                <Tabs.List aria-label={`${title} sections`} className="flex flex-wrap gap-1 sm:flex-nowrap sm:min-w-max">
                    {tabs.map(([label, count], index) => (
                        <Tabs.Trigger
                            key={label}
                            value={String(index)}
                            className="whitespace-nowrap border-b-2 border-transparent px-3.5 py-2.5 text-sm font-medium text-ink-500 hover:text-ink-800 data-[state=active]:border-brand-600 data-[state=active]:text-brand-800"
                        >
                            {label}
                            {count !== undefined && (
                                <span className="tnum ml-1.5 rounded-full bg-ink-100 px-1.5 py-0.5 text-[11px] leading-5 font-semibold text-ink-600">
                                    {count}
                                </span>
                            )}
                        </Tabs.Trigger>
                    ))}
                </Tabs.List>
            </div>
        </Card>
    );
}

/** The register heading stays inside `main`: the portal shell wraps live pages in a div, so a header above it would read as a second banner. */
export function Register({
    eyebrow,
    title,
    description,
    actions,
    tabs,
    active,
    select,
    children,
    overlay,
}: RegisterProps) {
    return (
        <>
            <main className="min-w-0 space-y-5">
                <PageHeader
                    eyebrow={eyebrow}
                    title={title}
                    description={description}
                    actions={actions}
                />
                {tabs ? (
                    <Tabs.Root
                        value={String(active)}
                        onValueChange={(value) => select?.(Number(value))}
                        className="space-y-5"
                    >
                        <RegisterTabs tabs={tabs} title={title} />
                        <Tabs.Content value={String(active)} className="space-y-5">
                            {children}
                        </Tabs.Content>
                    </Tabs.Root>
                ) : (
                    children
                )}
            </main>
            {overlay}
        </>
    );
}
