import { useEffect, useRef, useState, type ReactNode } from 'react';
import { createPortal } from 'react-dom';
import { listPosition, type Position } from './referenceListPosition';

type ReferenceResults = {
    /** Attach to the element that wraps the field; the list is measured against it. */
    watchAnchor: (node: HTMLDivElement | null) => void;
    /** The positioned list layer, or nothing while the list is hidden or still unmeasured. */
    results: (label: string, contents: ReactNode) => ReactNode;
};

/**
 * Places a reference list under its field without a second stack context: the layer is fixed to the
 * viewport and portalled into the closest dialog, so a modal keeps the results clickable and scrolled.
 */
export function useReferenceResults(visible: boolean): ReferenceResults {
    const anchor = useRef<HTMLDivElement | null>(null);
    const [position, setPosition] = useState<Position | null>(null);
    const [layer, setLayer] = useState<HTMLElement | null>(null);

    function watchAnchor(node: HTMLDivElement | null) {
        anchor.current = node;
        if (node === null) {
            return;
        }
        setLayer(node.closest('dialog, [role="dialog"]'));
    }

    useEffect(() => {
        if (!visible) {
            return;
        }
        const place = () => {
            if (anchor.current) {
                setPosition(listPosition(anchor.current));
            }
        };
        place();
        window.addEventListener('resize', place);
        window.addEventListener('scroll', place, true);

        return () => {
            window.removeEventListener('resize', place);
            window.removeEventListener('scroll', place, true);
        };
    }, [visible]);

    function results(label: string, contents: ReactNode): ReactNode {
        if (!visible || position === null) {
            return null;
        }

        return createPortal(
            <div
                role="region"
                aria-label={`${label} search results`}
                data-flipped={position.flipped ? 'true' : undefined}
                style={{
                    position: 'fixed',
                    top: position.top,
                    bottom: position.bottom,
                    left: position.left,
                    width: position.width,
                    zIndex: 60,
                }}
                onMouseDown={(event) => event.preventDefault()}
            >
                {contents}
            </div>,
            layer ?? document.body,
        );
    }

    return { watchAnchor, results };
}
