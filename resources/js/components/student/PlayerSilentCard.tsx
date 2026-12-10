import { Card } from '@/components/ui/layout/Card';
import { EmptyState } from '@/components/ui/feedback/EmptyState';

/** A column with nothing to read takes one quiet card; the grid never wraps a hollow panel. */
export function PlayerSilentCard({ icon, title, description }: {
    icon: string;
    title: string;
    description: string;
}) {
    return (
        <Card bodyClassName="p-0">
            <EmptyState
                icon={icon}
                title={title}
                description={description}
            />
        </Card>
    );
}
