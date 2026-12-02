import { Tooltip as TooltipPrimitive } from 'radix-ui';
import { useState, type ReactNode } from 'react';

type Props = {
    /** The explanation itself, shown on hover, on keyboard focus and on tap. */
    content: ReactNode;
    /** The control the explanation belongs to; it keeps its own element and label. */
    children: ReactNode;
    side?: 'top' | 'right' | 'bottom' | 'left';
};

/**
 * A short explanation anchored to one control. The content stays in the trigger's own subtree instead
 * of a body portal, because a modal drawer makes everything outside it inert; Escape dismisses it and
 * the pointer may cross onto it, which is what WCAG 1.4.13 asks of content shown on hover or focus.
 *
 * Radix ignores touch pointers and closes on any click, so a tap alone would never reach the content.
 * The click is taken over here and its default prevented, which keeps Radix's own close handler away.
 */
export function Tooltip({ content, children, side = 'top' }: Props) {
    const [open, setOpen] = useState(false);

    return (
        <TooltipPrimitive.Provider delayDuration={200} skipDelayDuration={300}>
            <TooltipPrimitive.Root onOpenChange={setOpen} open={open}>
                <TooltipPrimitive.Trigger
                    asChild
                    onClick={(event) => {
                        event.preventDefault();
                        setOpen(true);
                    }}
                >
                    {children}
                </TooltipPrimitive.Trigger>
                <TooltipPrimitive.Content
                    className="z-[60] max-w-[22rem] rounded-lg bg-ink-900 p-3 text-[12px] leading-relaxed text-white shadow-lg data-[state=closed]:hidden"
                    collisionPadding={12}
                    side={side}
                    sideOffset={6}
                >
                    {content}
                    <TooltipPrimitive.Arrow className="fill-ink-900" />
                </TooltipPrimitive.Content>
            </TooltipPrimitive.Root>
        </TooltipPrimitive.Provider>
    );
}
