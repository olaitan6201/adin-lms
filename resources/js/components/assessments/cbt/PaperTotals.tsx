type Props = {
    /** The marks typed across the paper so far. */
    assigned: string;
    /** The total this paper can reach. */
    obtainable: string;
    /** Whether more has been assigned than the paper can reach. */
    over: boolean;
};

/**
 * The running total of the paper. Past the obtainable total the sitting cannot be created, so the note
 * says what to change rather than only refusing.
 */
export function PaperTotals({ assigned, obtainable, over }: Props) {
    return (
        <div className="grid min-w-0 gap-1.5">
            <p role="status" className="text-sm font-medium text-ink-700">
                {assigned} of {obtainable === '' ? '0' : obtainable} marks assigned
            </p>
            {over && (
                <p role="alert" className="text-sm text-destructive">
                    The marks assigned ({assigned}) are more than the {obtainable} marks this paper can reach.
                    Reduce a mark or raise the total.
                </p>
            )}
        </div>
    );
}
