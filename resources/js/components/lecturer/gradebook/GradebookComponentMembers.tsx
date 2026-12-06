type Member = { title: string; maximum: string };

/** The course records that share one component's percentage. */
export function GradebookComponentMembers({ members }: { members: Member[] }) {
    if (members.length === 0) {
        return null;
    }

    return (
        <ul className="mt-3 divide-y divide-ink-100 rounded-lg border border-ink-100">
            {members.map((member) => (
                <li
                    key={member.title}
                    className="flex items-center justify-between gap-3 px-3 py-2"
                >
                    <span className="min-w-0 truncate text-[13px] text-ink-700">{member.title}</span>
                    <span className="tnum shrink-0 text-[12px] text-ink-500">{member.maximum} marks</span>
                </li>
            ))}
        </ul>
    );
}
