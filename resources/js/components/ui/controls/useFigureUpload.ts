import { useRef, useState } from 'react';
import { figureRejection, uploadFigure, type Figure, type FigureHandle } from './uploadFigure';

export type FigureStage = 'idle' | 'uploading' | 'describe';

type Settings = {
    /** The desk's figures endpoint. Absent means this editor takes no picture. */
    endpoint?: string;
    /** Put the uploaded picture at the caret, with the description the author chose. */
    insert: (figure: Figure) => void;
};

type Flow = {
    stage: FigureStage;
    percent: number;
    name: string;
    draft: string;
    error: string | null;
    pick: (file: File) => void;
    cancel: () => void;
    type: (value: string) => void;
    /** A null description means the author skipped, so the file name stands in. */
    finish: (description: string | null) => void;
};

/**
 * The steps between choosing a picture and it sitting in the question.
 *
 * A refusal is stated before anything is sent, the travel is measured so a slow connection shows
 * movement rather than a dead button, and the description is asked for once the picture is really
 * there. Cancelling mid-upload is silent: the author changed their mind, nothing went wrong.
 */
export function useFigureUpload({ endpoint, insert }: Settings): Flow {
    const [stage, setStage] = useState<FigureStage>('idle');
    const [percent, setPercent] = useState(0);
    const [name, setName] = useState('');
    const [draft, setDraft] = useState('');
    const [error, setError] = useState<string | null>(null);
    const pending = useRef<Figure | null>(null);
    const request = useRef<FigureHandle | null>(null);

    function reset() {
        pending.current = null;
        request.current = null;
        setPercent(0);
        setName('');
        setDraft('');
        setStage('idle');
    }

    function refuse(message: string) {
        pending.current = null;
        request.current = null;
        setPercent(0);
        setName('');
        setStage('idle');
        setError(message);
    }

    function pick(file: File) {
        if (endpoint === undefined) {
            return;
        }

        const refusal = figureRejection(file);

        if (refusal !== null) {
            setError(refusal);
            return;
        }

        setError(null);
        setName(file.name);
        setPercent(0);
        setStage('uploading');

        const handle = uploadFigure(endpoint, file, setPercent);

        request.current = handle;
        handle.promise.then(
            (figure) => {
                pending.current = { src: figure.src, alt: figure.alt === '' ? file.name : figure.alt };
                setDraft(figure.alt);
                setPercent(100);
                setStage('describe');
            },
            (failure: unknown) => {
                if (failure instanceof Error && failure.message === 'cancelled') {
                    reset();
                    return;
                }

                refuse(failure instanceof Error ? failure.message : 'Could not add the picture.');
            },
        );
    }

    function cancel() {
        request.current?.cancel();
    }

    function finish(description: string | null) {
        const figure = pending.current;

        if (figure === null) {
            reset();
            return;
        }

        insert({ src: figure.src, alt: description === null || description.trim() === '' ? figure.alt : description.trim() });
        reset();
    }

    return { stage, percent, name, draft, error, pick, cancel, type: setDraft, finish };
}

export type FigureUpload = ReturnType<typeof useFigureUpload>;
