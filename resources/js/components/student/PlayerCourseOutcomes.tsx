import { Card } from '@/components/ui/layout/Card';

/**
 * What the course sets out to teach, read from the curriculum register through the player payload. The
 * statements carry no identity of their own in that payload, so a statement is its own row key.
 */
export function PlayerCourseOutcomes({ outcomes }: { outcomes: string[] }) {
    if (outcomes.length === 0) {
        return null;
    }

    return (
        <Card title="Learning outcomes">
            <ul className="space-y-1.5">
                {outcomes.map((outcome) => (
                    <li
                        key={outcome}
                        className="flex gap-2 text-[13.5px] leading-relaxed text-ink-600"
                    >
                        <span className="mt-1.5 h-1.5 w-1.5 shrink-0 rounded-full bg-brand-500" />
                        {outcome}
                    </li>
                ))}
            </ul>
        </Card>
    );
}
