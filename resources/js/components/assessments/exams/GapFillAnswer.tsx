import { gapOrdinal, splitAtGapMarkers } from '../questions/gapMarkers';
import { PromptText } from '../questions/PromptText';

type Props = {
    prompt: string;
    answers: Record<string, string>;
    active: boolean;
    onChange: (marker: string, value: string) => void;
};

/** One blank in the sentence, sitting where the lecturer put the marker. */
function Blank({
    marker,
    value,
    active,
    onChange,
}: {
    marker: string;
    value: string;
    active: boolean;
    onChange: (marker: string, value: string) => void;
}) {
    return (
        <input
            type="text"
            value={value}
            disabled={!active}
            title={`Gap ${gapOrdinal(marker)}`}
            aria-label={`Answer for gap ${gapOrdinal(marker)}`}
            className="mx-1 inline-block h-8 w-40 rounded-md border border-ink-300 px-2 align-middle text-sm font-normal"
            onChange={(event) => onChange(marker, event.target.value)}
        />
    );
}

/**
 * A fill-the-gap question as the candidate answers it.
 *
 * The boxes are set inside the sentence rather than listed under it, so it is obvious which blank
 * each answer belongs to. Each box is saved under its own marker.
 */
export function GapFillAnswer({ prompt, answers, active, onChange }: Props) {
    const parts = splitAtGapMarkers(prompt);

    return (
        <div className="grid min-w-0 gap-2">
            <p className="font-semibold leading-8">
                {parts.map((part, index) => {
                    if (part.type === 'gap') {
                        return (
                            <Blank
                                key={index}
                                marker={part.marker}
                                value={answers[part.marker] ?? ''}
                                active={active}
                                onChange={onChange}
                            />
                        );
                    }

                    return (
                        <span key={index} className="whitespace-pre-wrap">
                            <PromptText text={part.text} />
                        </span>
                    );
                })}
            </p>
            <span className="hint">
                Answer every box. Capitalisation and extra spaces are not marked.
            </span>
        </div>
    );
}
