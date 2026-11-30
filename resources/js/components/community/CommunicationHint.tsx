/**
 * Explains where a record is authored instead of leaving a dead control behind.
 *
 * A disabled button whose reason is only a native tooltip cannot be reached by
 * keyboard and is announced inconsistently by assistive technology, so the
 * reason ships as copy every reader gets (WCAG 2.2 AA, name/role/value).
 */
export function CreationHint({ children }: { children: string }) {
    return (
        <p className="max-w-[260px] text-[12px] leading-snug text-ink-500">
            {children}
        </p>
    );
}
