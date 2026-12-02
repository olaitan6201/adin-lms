import { useRef, type RefObject } from 'react';
import { Icon } from '@/components/icons/Icon';
import { DropdownMenu } from 'radix-ui';

/** One entry of an Actions menu: a link the browser follows, or a handler the desk owns. */
export type ActionItem = {
    label: string;
    icon?: string;
    danger?: boolean;
} & (
    | { href: string; download?: boolean; onSelect?: never }
    | { onSelect: () => void; href?: never; download?: never }
);

const row = 'flex w-full items-center gap-2 rounded-lg px-2.5 py-1.5 text-left text-[13px] outline-none data-[highlighted]:bg-ink-50';

/**
 * Several actions for one record behind a single button so a table row and a card header stay readable.
 * Items that hand the screen to a panel keep focus there; a dismissed menu still returns it to the button.
 */
export function ActionMenu({ label = 'Actions', items }: { label?: string; items: ActionItem[] }) {
    const handedRef = useRef(false);

    return (
        <DropdownMenu.Root>
            <DropdownMenu.Trigger className="btn btn-outline btn-sm">
                <span>{label}</span>
                <Icon
                    name="chevronDown"
                    className="size-3.5 text-ink-400"
                />
            </DropdownMenu.Trigger>
            <DropdownMenu.Portal>
                <DropdownMenu.Content
                    align="end"
                    sideOffset={6}
                    collisionPadding={12}
                    onCloseAutoFocus={(event) => {
                        if (handedRef.current) {
                            event.preventDefault();
                            handedRef.current = false;
                        }
                    }}
                    className="z-50 min-w-[196px] rounded-xl border border-ink-100 bg-white p-1.5 shadow-xl"
                >
                    {items.map((item) => (
                        <MenuRow
                            key={item.label}
                            item={item}
                            handedRef={handedRef}
                        />
                    ))}
                </DropdownMenu.Content>
            </DropdownMenu.Portal>
        </DropdownMenu.Root>
    );
}

function MenuRow({ item, handedRef }: { item: ActionItem; handedRef: RefObject<boolean> }) {
    const tone = item.danger
        ? `${row} text-rose-700 data-[highlighted]:bg-rose-50`
        : `${row} text-ink-700`;
    const content = (
        <>
            {item.icon && (
                <Icon
                    name={item.icon}
                    className="size-4 text-ink-400"
                />
            )}
            <span>{item.label}</span>
        </>
    );

    const run = item.onSelect;

    if (run !== undefined) {
        return (
            <DropdownMenu.Item
                className={tone}
                onSelect={() => {
                    handedRef.current = true;
                    run();
                }}
            >
                {content}
            </DropdownMenu.Item>
        );
    }

    return (
        <DropdownMenu.Item asChild>
            <a
                className={tone}
                href={item.href}
                download={item.download === true ? '' : undefined}
            >
                {content}
            </a>
        </DropdownMenu.Item>
    );
}
