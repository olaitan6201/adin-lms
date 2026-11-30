import { Badge } from '@/components/ui/data-display/Badge';
import { checkTones } from './uploadRules';
import type { UploadGroupRow } from './uploadAllowList';

/**
 * The 'Accepted types' column: chips for the extensions the institution admits, or the accepted
 * summary when the group carries none — a links group has no file type to chip.
 */
export function AcceptedTypes({ row }: { row: UploadGroupRow }) {
    if (row.extensions.length === 0) {
        return <span className="font-mono text-[11.5px] text-ink-600">{row.accepted}</span>;
    }

    return (
        <span className="flex flex-wrap gap-1">
            {row.extensions.map((extension) => (
                <span
                    className="rounded-md border border-ink-200 bg-ink-50 px-1.5 py-0.5 font-mono text-[11.5px] text-ink-700"
                    key={extension}
                >
                    {extension.toUpperCase()}
                </span>
            ))}
        </span>
    );
}

/** The 'Validation' column: one badge per check UploadAllowList reports for the group. */
export function ValidationChecks({ row }: { row: UploadGroupRow }) {
    return (
        <span className="flex flex-wrap gap-1">
            {row.checks.map((check) => (
                <Badge key={check.mode} tone={checkTones[check.mode] ?? 'slate'}>
                    {check.label}
                </Badge>
            ))}
        </span>
    );
}
