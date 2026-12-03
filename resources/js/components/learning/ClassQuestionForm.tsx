import { useEffect, useId, useRef, useState, type FormEvent } from 'react';
import { ClassroomQuestionError, requestClassQuestions } from './classroomRequests';

export function ClassQuestionForm({ url, answer = false, initial = '', saved }: {
    url: string;
    answer?: boolean;
    initial?: string;
    saved: () => void;
}) {
    const id = useId();
    const [text, setText] = useState(initial);
    const [busy, setBusy] = useState(false);
    const [error, setError] = useState('');
    const [message, setMessage] = useState('');
    const request = useRef<AbortController | null>(null);
    const mounted = useRef(true);

    useEffect(() => {
        mounted.current = true;
        return () => {
            mounted.current = false;
            request.current?.abort();
        };
    }, []);

    async function submit(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        event.stopPropagation();
        if (request.current || !text.trim()) {
            return;
        }

        const controller = new AbortController();
        request.current = controller;
        const deadline = setTimeout(() => controller.abort(), 15000);
        setBusy(true);
        setError('');
        setMessage('');
        try {
            await requestClassQuestions(url, controller.signal, answer ? { answer: text.trim() } : { body: text.trim() });
            if (mounted.current) {
                if (!answer) {
                    setText('');
                }

                setMessage(answer ? 'Reply saved.' : 'Question posted.');
                saved();
            }
        } catch (failure) {
            if (mounted.current) {
                setError(failure instanceof ClassroomQuestionError
                    ? failure.message
                    : 'No confirmation received. Your draft has been kept. Refresh before retrying to avoid a duplicate.');
            }
        } finally {
            clearTimeout(deadline);
            request.current = null;
            if (mounted.current) {
                setBusy(false);
            }
        }
    }

    return (
        <form className="space-y-2" onSubmit={submit} aria-busy={busy}>
            <label className="block" htmlFor={id}>{answer ? 'Staff reply' : 'Ask a question'}</label>
            <textarea
                id={id}
                className="input min-h-24"
                value={text}
                onChange={(event) => setText(event.target.value)}
                maxLength={2000}
                required
                disabled={busy}
                aria-invalid={Boolean(error)}
                aria-describedby={`${id}-status`}
            />
            <div id={`${id}-status`}>
                {error && <p className="text-sm text-rose-700" role="alert">{error}</p>}
                {message && <p className="text-sm text-brand-700" role="status">{message}</p>}
            </div>
            <button type="submit" className="btn btn-primary btn-sm" disabled={busy || !text.trim()}>
                {busy ? 'Saving…' : answer ? 'Save reply' : 'Post question'}
            </button>
        </form>
    );
}
