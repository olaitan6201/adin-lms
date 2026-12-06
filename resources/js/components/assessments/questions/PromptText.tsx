import { splitAtFigures, type TextPart } from './figures';
import { gapOrdinal, splitAtGapMarkers } from './gapMarkers';

/** One piece of the question text: the words as written, or the figure in place of them. */
function WrittenPart({ part }: { part: TextPart }) {
    if (part.type !== 'figure') {
        return <>{part.text}</>;
    }

    return (
        <img
            src={part.src}
            alt={part.alt === '' ? 'Figure in the question' : part.alt}
            className="my-3 block max-w-full rounded-lg border border-ink-200"
        />
    );
}

/**
 * One blank, numbered the way the accepted-answer lists number it.
 *
 * The record letters the blanks `a, b, c…` for the marking key; readers are shown the ordinal instead.
 */
function GapPart({ marker }: { marker: string }) {
    const position = gapOrdinal(marker);

    return (
        <span className="gap-ordinal" role="img" aria-label={`Gap ${position}`}>
            {position}
        </span>
    );
}

/**
 * Question text as a person reads it: pictures shown in place, each blank shown as its number.
 *
 * Used by anyone looking at a written question, so the marker syntax never reaches the screen.
 */
export function PromptText({ text }: { text: string }) {
    return (
        <>
            {splitAtGapMarkers(text).map((part, index) => {
                if (part.type === 'gap') {
                    return <GapPart key={index} marker={part.marker} />;
                }

                return (
                    <span key={index} className="whitespace-pre-wrap">
                        {splitAtFigures(part.text).map((piece, at) => (
                            <WrittenPart key={at} part={piece} />
                        ))}
                    </span>
                );
            })}
        </>
    );
}
