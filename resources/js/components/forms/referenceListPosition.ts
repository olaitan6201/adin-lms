export type Position = {
    top?: number;
    bottom?: number;
    left: number;
    width: number;
    flipped: boolean;
};

/** The fixed-position containing block a layer establishes, measured in viewport pixels. */
export type FixedOrigin = {
    left: number;
    top: number;
    bottom: number;
};

const listHeight = 264;
const gap = 4;

export function listPosition(anchor: HTMLElement, origin?: FixedOrigin): Position {
    const rect = anchor.getBoundingClientRect();
    const viewportWidth = window.visualViewport?.width ?? window.innerWidth;
    const viewportHeight = window.visualViewport?.height ?? window.innerHeight;
    const width = Math.min(rect.width, viewportWidth - 16);
    const left = Math.min(Math.max(8, rect.left), viewportWidth - width - 8);
    const below = rect.bottom + gap;
    const originLeft = origin?.left ?? 0;
    const originTop = origin?.top ?? 0;
    const originBottom = origin?.bottom ?? window.innerHeight;

    if (below + listHeight > viewportHeight && rect.top > listHeight) {
        return {
            bottom: originBottom - rect.top + gap,
            left: left - originLeft,
            width,
            flipped: true,
        };
    }

    return { top: below - originTop, left: left - originLeft, width, flipped: false };
}
