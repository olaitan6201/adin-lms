import type { ReactNode } from 'react';
import { ChevronDown } from 'lucide-react';
import { Button } from '@/components/ui/button';
import { Collapsible, CollapsibleContent, CollapsibleTrigger } from '@/components/ui/collapsible';

export function Disclosure({ label, children, open, onOpenChange }: {
    label: string;
    children: ReactNode;
    /** Left unset the panel keeps its own state. Set it when a send has to fold the panel away. */
    open?: boolean;
    onOpenChange?: (open: boolean) => void;
}) {
    return (
        <Collapsible
            onOpenChange={onOpenChange}
            open={open}
        >
            <CollapsibleTrigger asChild>
                <Button variant="outline" className="group">
                    {label}
                    <ChevronDown aria-hidden="true" size={14} className="group-data-[state=open]:rotate-180" />
                </Button>
            </CollapsibleTrigger>
            <CollapsibleContent className="pt-3">{children}</CollapsibleContent>
        </Collapsible>
    );
}
