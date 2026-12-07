import { Link } from '@inertiajs/react';

/**
 * Where a learner contests a number. The prototype's second sentence — "Queries are recorded against the
 * result" — is dropped: no query or dispute record exists, so the copy stops at the one true destination.
 */
export function ResultsQuery({ href }: { href: string }) {
    return (
        <div className="mt-4 rounded-xl bg-ink-50 p-3.5">
            <p className="text-[12px] font-semibold text-ink-700">Query a result</p>
            <p className="mt-1 text-xs leading-relaxed text-ink-500">
                If a score looks wrong, message the examination officer through{' '}
                <Link
                    aria-label="Open Communication to query a result"
                    className="link underline"
                    href={href}
                >
                    Communication
                </Link>
                .
            </p>
        </div>
    );
}
