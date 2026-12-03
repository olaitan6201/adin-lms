import { ClassQuestionForm } from './ClassQuestionForm';
import { useSessionQuestions } from './useSessionQuestions';

export function SessionQuestions({ url }: { url: string }) {
    const { data, loading, error, paused, refresh } = useSessionQuestions(url);

    return (
        <div className="space-y-4 text-sm">
            <div className="flex flex-wrap items-center justify-between gap-2">
                <p className="text-ink-500">Questions and replies are visible to this class.</p>
                <button
                    type="button"
                    className="btn btn-outline btn-sm"
                    disabled={loading}
                    onClick={refresh}
                >
                    Refresh
                </button>
            </div>
            {loading && <p role="status">Loading questions…</p>}
            {error && (
                <div className="space-y-2" role="alert">
                    <p className="text-rose-700">{error}</p>
                    {data && <p>The displayed questions may be out of date.</p>}
                    <button type="button" className="btn btn-outline btn-sm" onClick={refresh}>Retry</button>
                </div>
            )}
            {paused && <p role="status">Automatic updates paused. Refresh to check for new questions.</p>}
            {data && (
                <>
                    {data.questions.length === 0 ? (
                        <p className="rounded-lg border border-ink-100 p-4 text-ink-500">No questions yet.</p>
                    ) : (
                        <ol className="space-y-3" aria-label="Session questions">
                            {data.questions.map((question) => (
                                <li key={question.id} className="space-y-3 rounded-lg border border-ink-100 p-3">
                                    <div>
                                        <p className="font-semibold text-ink-800">{question.author}</p>
                                        <time className="text-xs text-ink-500" dateTime={question.createdAt}>
                                            {new Date(question.createdAt).toLocaleString()}
                                        </time>
                                    </div>
                                    <p className="whitespace-pre-wrap break-words">{question.body}</p>
                                    {question.answer !== null && (
                                        <div className="space-y-1 border-l-2 border-brand-200 pl-3">
                                            <p className="font-medium">{question.answeredBy ?? 'Staff'} replied</p>
                                            <p className="whitespace-pre-wrap break-words">{question.answer}</p>
                                        </div>
                                    )}
                                    {data.canAnswer && question.answerUrl && (
                                        <details>
                                            <summary className="cursor-pointer font-medium text-brand-700">
                                                {question.answer ? 'Edit reply' : 'Reply'}
                                            </summary>
                                            <div className="mt-3">
                                                <ClassQuestionForm
                                                    url={question.answerUrl}
                                                    answer
                                                    initial={question.answer ?? ''}
                                                    saved={refresh}
                                                />
                                            </div>
                                        </details>
                                    )}
                                </li>
                            ))}
                        </ol>
                    )}
                    {data.canAsk ? (
                        <ClassQuestionForm url={url} saved={refresh} />
                    ) : (
                        <p className="text-ink-500">Questions are read-only for this session.</p>
                    )}
                </>
            )}
        </div>
    );
}
