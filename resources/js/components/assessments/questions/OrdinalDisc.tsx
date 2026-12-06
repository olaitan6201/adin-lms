type Props = {
    position: number;
    amber?: boolean;
};

/**
 * The number shared by a row on this form and the thing it answers.
 *
 * The same disc appears beside a gap in the question and beside its answer list, so the pairing reads
 * without anyone learning a notation.
 */
export function OrdinalDisc({ position, amber = false }: Props) {
    const tone = amber
        ? 'bg-amber-50 text-amber-800 ring-amber-300'
        : 'bg-brand-50 text-brand-800 ring-brand-200';

    return (
        <span
            aria-hidden={true}
            className={`inline-flex size-5 shrink-0 items-center justify-center rounded-full text-[11px] font-semibold ring-1 ring-inset tnum ${tone}`}
        >
            {position}
        </span>
    );
}
