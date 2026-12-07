import { Fragment } from 'react';
import type { PaperRow } from './usePaperRows';

/**
 * The paper as the form posts it: each question in the order it was picked, beside the mark it carries.
 *
 * The questions and their marks are set inside the bank dialogs, which are not fields of this form, so the
 * rows are written out here from the same list the dialogs changed.
 */
export function PaperFields({ rows }: { rows: PaperRow[] }) {
    return (
        <>
            {rows.map((row, index) => (
                <Fragment key={row.question}>
                    <input
                        type="hidden"
                        name={`paper[${index}][question]`}
                        value={row.question}
                    />
                    <input
                        type="hidden"
                        name={`paper[${index}][points]`}
                        value={row.points}
                    />
                </Fragment>
            ))}
        </>
    );
}
