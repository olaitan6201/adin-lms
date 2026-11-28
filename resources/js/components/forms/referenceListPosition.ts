export type Position = {
    top?: number;
    bottom?: number;
    left: number;
    width: number;
    flipped: boolean;
};

const listHeight = 264;
const gap = 4;

export function listPosition(anchor: HTMLElement): Position {
    const rect = anchor.getBoundingClientRect();
    const viewportWidth = window.visualViewport?.width ?? window.innerWidth;
    const viewportHeight = window.visualViewport?.height ?? window.innerHeight;
    const width = Math.min(rect.width, viewportWidth - 16);
    const left = Math.min(Math.max(8, rect.left), viewportWidth - width - 8);
    const below = rect.bottom + gap;

    if (below + listHeight > viewportHeight && rect.top > listHeight) {
        return { bottom: window.innerHeight - rect.top + gap, left, width, flipped: true };
    }

    return { top: below, left, width, flipped: false };
}