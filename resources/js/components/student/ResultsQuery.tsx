import { Link } from '@inertiajs/react';
import { Section } from '@/components/overview/AdminOverviewSection';

/**
 * Where a learner contests a number. The prototype's second sentence — "Queries are recorded against the
 * result" — is dropped: no query or dispute record exists, so the copy stops at the one true destination.
 */
export function ResultsQuery({ href }: { href: string }) {
    return (
        <Section title="Query a result">
            <p className="max-w-3xl text-[13px] leading-relaxed text-ink-500">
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
        </Section>
    );
}
