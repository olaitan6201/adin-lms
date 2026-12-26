import { useRef, type ReactNode } from 'react';
import { Tabs as TabPrimitive } from 'radix-ui';
import { Card } from '@/components/ui/layout/Card';

type TabItem = {
    id: string;
    label: ReactNode;
    count?: number;
    content: ReactNode
};

type TabsProps = {
    label: string;
    items: TabItem[];
    active?: string;
    defaultActive?: string;
    onChange?: (id: string) => void;
    notice?: ReactNode;
};

export function Tabs({ label, items, active, defaultActive, onChange, notice }: TabsProps) {
    const strip = useRef<HTMLDivElement>(null);

    function change(id: string) {
        onChange?.(id);
        requestAnimationFrame(() => {
            strip.current?.querySelector<HTMLElement>('[role="tab"][data-state="active"]')?.focus();
        });
    }

    return (
        <TabPrimitive.Root value={active} defaultValue={defaultActive ?? items[0]?.id} onValueChange={change}>
            <Card bodyClassName="p-0">
                <div ref={strip} className="overflow-x-auto border-b border-ink-100" data-scroll>
                    <TabPrimitive.List aria-label={label} className="flex flex-wrap gap-1 sm:flex-nowrap sm:min-w-max">
                        {items.map(({ id, label: tabLabel, count }) => (
                            <TabPrimitive.Trigger
                                key={id}
                                value={id}
                                className="whitespace-nowrap border-b-2 border-transparent px-3.5 py-2.5 text-sm font-medium text-ink-500 transition-colors hover:text-ink-800 focus-visible:ring-inset data-[state=active]:border-brand-600 data-[state=active]:text-brand-800"
                            >
                                {tabLabel}
                                {count != null && (
                                    <span className="tnum ml-1.5 rounded-full bg-ink-100 px-1.5 py-0.5 text-[11px] font-semibold text-ink-600">
                                        {count}
                                    </span>
                                )}
                            </TabPrimitive.Trigger>
                        ))}
                    </TabPrimitive.List>
                </div>
            </Card>
            {notice}
            {items.map(({ id, content }) => (
                <TabPrimitive.Content key={id} value={id}>
                    {content}
                </TabPrimitive.Content>
            ))}
        </TabPrimitive.Root>
    );
}
