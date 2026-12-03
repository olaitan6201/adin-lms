import { Action } from '@/components/ui/controls/Action';
import { Card } from '@/components/ui/layout/Card';

export function DiscussionsTab({ discussion }: { discussion: { title: string; copy: string; href: string } }) {
    return (
        <Card title={discussion.title}>
            <p className="text-[13px] leading-relaxed text-ink-500">{discussion.copy}</p>
            <div className="mt-4">
                <Action icon="chat" href={discussion.href}>
                    Open course forum
                </Action>
            </div>
        </Card>
    );
}
