export type Position = {
    top: number;
    left: number;
    width: number;
};

const listHeight = 264;

export function listPosition(anchor: HTMLElement): Position {
    const rect = anchor.getBoundingClientRect();
    const width = rect.width;
    const left = Math.min(Math.max(8, rect.left), window.innerWidth - width - 8);
    const below = rect.bottom + 4;
    const top = below + listHeight > window.innerHeight && rect.top > listHeight
        ? rect.top - listHeight
        : below;

    return { top, left, width };
}