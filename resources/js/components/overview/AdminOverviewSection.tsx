import type { ReactNode } from 'react';
import { Card } from '@/components/ui/layout/Card';

export function Section({ title, subtitle, actions, children }: {
    title: string;
    subtitle?: string;
    actions?: ReactNode;
    children: ReactNode;
}) {
    return (
        <Card title={title} subtitle={subtitle} actions={actions}>
            {children}
        </Card>
    );
}
