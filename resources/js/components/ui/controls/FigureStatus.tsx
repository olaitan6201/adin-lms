import { useEffect, useId, useRef } from 'react';
import { Action } from '@/components/ui/controls/Action';
import { Input } from '@/components/ui/input';
import type { FigureUpload } from './useFigureUpload';

const altHint =
    'Readers who cannot see the picture hear only this. “Graph of growth rate against temperature” is more use than a file name.';

/** Movement while a picture travels, so a slow connection does not look like a dead button. */
export function FigureProgress({
    name,
    percent,
    onCancel,
}: {
    name: string;
    percent: number;
    onCancel: () => void;
}) {
    const announced = Math.round(percent / 25) * 25;

    return (
        <div
            role="status"
            className="rounded-lg border border-ink-100 bg-ink-50 p-3 text-[13px] text-ink-800"
        >
            <p>
                Adding picture · {name}
            </p>
            <div className="prog-track mt-2">
                <div className="prog-fill" style={{ width: `${percent}%` }} />
            </div>
            <span className="sr-only">{`Adding picture ${announced} per cent complete`}</span>
            <div className="mt-2 flex justify-end">
                <Action
                    size="sm"
                    variant="ghost"
                    onClick={onCancel}
                >
                    Cancel
                </Action>
            </div>
        </div>
    );
}

/**
 * Ask for the words that stand in for the picture, once and at the moment it is added.
 *
 * Skipping is allowed: the file name the server returned stays as the description.
 */
export function FigureAltCard({
    name,
    draft,
    onDraft,
    onSave,
    onSkip,
}: {
    name: string;
    draft: string;
    onDraft: (value: string) => void;
    onSave: () => void;
    onSkip: () => void;
}) {
    const identifiers = useId();
    const field = useRef<HTMLInputElement>(null);

    useEffect(() => {
        field.current?.focus();
    }, []);

    return (
        <div className="rounded-lg border border-ink-100 bg-ink-50 p-3">
            <label
                htmlFor={`${identifiers}-alt`}
                className="text-sm font-medium text-ink-800"
            >
                Describe this picture
            </label>
            <Input
                id={`${identifiers}-alt`}
                ref={field}
                value={draft}
                maxLength={191}
                className="mt-2"
                aria-describedby={`${identifiers}-hint`}
                onChange={(event) => onDraft(event.target.value)}
            />
            <p id={`${identifiers}-hint`} className="hint">
                {altHint}
            </p>
            <div className="mt-2 flex flex-wrap justify-end gap-2">
                <Action
                    size="sm"
                    variant="ghost"
                    onClick={onSkip}
                >
                    Skip for now
                </Action>
                <Action
                    size="sm"
                    variant="primary"
                    onClick={onSave}
                >
                    Save description
                </Action>
            </div>
            <p className="sr-only">{`Picture ${name} is waiting for a description`}</p>
        </div>
    );
}

/**
 * Whatever the picture is doing at the moment: travelling, or waiting for words.
 *
 * Both belong under the field the picture is being added to. The bar answers "is it stuck" and the card
 * answers "what now", which is all an author needs of an upload they did not ask to watch.
 */
export function FigureStatus({ figure }: { figure: FigureUpload }) {
    if (figure.stage === 'uploading') {
        return (
            <div className="mt-2">
                <FigureProgress name={figure.name} percent={figure.percent} onCancel={figure.cancel} />
            </div>
        );
    }

    if (figure.stage !== 'describe') {
        return null;
    }

    return (
        <div className="mt-2">
            <FigureAltCard
                name={figure.name}
                draft={figure.draft}
                onDraft={figure.type}
                onSave={() => figure.finish(figure.draft)}
                onSkip={() => figure.finish(null)}
            />
        </div>
    );
}
