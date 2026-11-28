import { Link } from '@inertiajs/react';
import { useState } from 'react';
import { focusAfterRegistryNavigation } from './registryFocus';

export function RegistryPagination({ label, item, previous, next, headingId }: {
    label: string;
    item: string;
    previous: string | null;
    next: string | null;
    headingId: string;
}) {
    const [pending, setPending] = useState(false);
    if (!previous && !next) {
        return null;
    }

    function focusHeading() {
        focusAfterRegistryNavigation(headingId);
    }

    const start = () => setPending(true);
    const finish = () => setPending(false);

    return (
        <nav aria-label={label} className="flex flex-wrap gap-4">
            {previous && (
                <Link
                    className="inline-flex min-h-11 items-center underline"
                    href={previous}
                    onStart={start}
                    onFinish={finish}
                    onSuccess={focusHeading}
                >
                    Previous {item}
                </Link>
            )}
            {next && (
                <Link
                    className="inline-flex min-h-11 items-center underline"
                    href={next}
                    onStart={start}
                    onFinish={finish}
                    onSuccess={focusHeading}
                >
                    Next {item}
                </Link>
            )}
            {pending && <p role="status">Loading page…</p>}
        </nav>
    );
}