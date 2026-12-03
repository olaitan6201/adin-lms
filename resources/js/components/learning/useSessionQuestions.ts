import { useEffect, useState } from 'react';
import type { ClassQuestions } from '@/types/learning/classroom';
import { ClassroomQuestionError, requestClassQuestions } from './classroomRequests';

function isQuestionData(value: unknown): value is ClassQuestions {
    if (!value || typeof value !== 'object' || !('questions' in value)) {
        return false;
    }

    return 'canAsk' in value && typeof value.canAsk === 'boolean'
        && 'canAnswer' in value && typeof value.canAnswer === 'boolean'
        && Array.isArray(value.questions) && value.questions.every((question: unknown) => {
            if (!question || typeof question !== 'object') {
                return false;
            }

            return ['id', 'body', 'author', 'createdAt'].every((field) => {
                return field in question && typeof Reflect.get(question, field) === 'string';
            }) && ['answer', 'answeredBy', 'answerUrl'].every((field) => {
                return field in question && (Reflect.get(question, field) === null
                    || typeof Reflect.get(question, field) === 'string');
            });
        });
}

export function useSessionQuestions(url: string) {
    const [data, setData] = useState<ClassQuestions | null>(null);
    const [loading, setLoading] = useState(true);
    const [error, setError] = useState('');
    const [paused, setPaused] = useState(false);
    const [revision, setRevision] = useState(0);

    useEffect(() => {
        let stopped = false;
        let rounds = 0;
        let timer: ReturnType<typeof setTimeout>;
        let active: AbortController | undefined;

        function schedule() {
            rounds += 1;
            if (rounds >= 60) {
                setPaused(true);
                return;
            }

            timer = setTimeout(() => {
                if (document.visibilityState === 'visible') {
                    void load();
                } else {
                    schedule();
                }
            }, 15000);
        }

        async function load() {
            active = new AbortController();
            const deadline = setTimeout(() => active?.abort(), 10000);
            try {
                const result: unknown = await requestClassQuestions(url, active.signal);
                if (!isQuestionData(result)) {
                    throw new Error('The question list could not be read. Please retry.');
                }

                if (!stopped) {
                    setData(result);
                    setError('');
                    schedule();
                }
            } catch (failure) {
                if (!stopped) {
                    if (failure instanceof ClassroomQuestionError && [401, 403, 404, 419].includes(failure.status)) {
                        setData(null);
                    }

                    setError(failure instanceof ClassroomQuestionError
                        ? failure.message
                        : 'Questions could not be refreshed. Your draft has been kept. Check your connection and retry.');
                }
            } finally {
                clearTimeout(deadline);
                if (!stopped) {
                    setLoading(false);
                }
            }
        }

        void load();
        return () => {
            stopped = true;
            clearTimeout(timer);
            active?.abort();
        };
    }, [url, revision]);

    function refresh() {
        setLoading(true);
        setPaused(false);
        setRevision((current) => current + 1);
    }

    return { data, loading, error, paused, refresh };
}
