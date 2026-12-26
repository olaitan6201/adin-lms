import { Button } from '@/components/ui/button';
import { Collapsible, CollapsibleContent, CollapsibleTrigger } from '@/components/ui/collapsible';
import { ChevronsUpDown } from 'lucide-react';
import { useState, type ReactNode } from 'react';

type Props = {
    label: string;
    children: ReactNode;
    defaultOpen?: boolean;
    className?: string;
    /**
     * Keeps the panel's contents out of the page until it is first opened.
     *
     * A collapsed authoring form is not a form anyone is using, and the controls inside it can cost more to
     * download than the whole page they sit on. Once opened the contents stay mounted, so what a person had
     * typed survives closing the panel again.
     */
    deferred?: boolean;
};

export function CourseDisclosure({ label, children, defaultOpen, className, deferred = false }: Props) {
    const [opened, setOpened] = useState(defaultOpen ?? !deferred);

    return (
        <Collapsible
            defaultOpen={defaultOpen}
            className={className}
            onOpenChange={(next: boolean) => setOpened(opened || next)}
        >
            <CollapsibleTrigger asChild>
                <Button type="button" variant="outline" className="h-auto max-w-full whitespace-normal text-start">
                    <span className="min-w-0 wrap-anywhere">{label}</span>
                    <ChevronsUpDown aria-hidden="true" />
                </Button>
            </CollapsibleTrigger>
            <CollapsibleContent forceMount className="data-[state=closed]:hidden">
                {(opened || !deferred) && children}
            </CollapsibleContent>
        </Collapsible>
    );
}
