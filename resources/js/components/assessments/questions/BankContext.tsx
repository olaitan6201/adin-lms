/**
 * The bank a question already belongs to, stated rather than asked.
 *
 * A bank is named when it is created and a revision never moves or renames one, so this is written as
 * plain text at the top of the editor. It is deliberately not a disabled input: a greyed field reads to a
 * non-technical lecturer as something broken that they have to fix before carrying on.
 */
export function BankContext({
    topic,
    course,
    revision,
}: {
    topic: string;
    course?: string;
    revision?: number;
}) {
    return (
        <div className="rounded-lg border border-ink-100 bg-ink-50 px-3.5 py-2.5">
            <span className="label">Question bank</span>
            <p className="text-[13px] font-medium text-ink-800">{topic}</p>
            {course && <p className="text-[11.5px] text-ink-500">{course}</p>}
            {revision !== undefined && <p className="text-[11.5px] text-ink-500">Revision {revision}</p>}
        </div>
    );
}
