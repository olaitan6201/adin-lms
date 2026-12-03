import { Card } from '@/components/ui/layout/Card';
import { Badge } from '@/components/ui/data-display/Badge';
import { Table } from '@/components/ui/data-display/Table';
import type { AllocationRequestRow } from '@/types/registry/delivery';

/**
 * The courses lecturers asked the academic office to assign them, filed from their courses screen.
 * Read-only on purpose: the request is a record for the office to act on, not a desk workflow.
 */
export function AllocationRequestQueue({ requests }: { requests: AllocationRequestRow[] }) {
    return (
        <Card
            title="Allocation requests"
            subtitle="Courses lecturers asked to be assigned, newest first"
            actions={<Badge tone="amber">{requests.length} listed</Badge>}
        >
            <Table
                columns={['Lecturer', 'Course', 'Note', 'Requested']}
                empty="No lecturer has requested an allocation yet."
                rowKeys={requests.map((request) => request.id)}
                scrollLabel="Lecturer allocation requests"
                rows={requests.map((request) => [
                    <span key="lecturer" className="text-[13px] font-medium text-ink-800">
                        {request.lecturer}
                    </span>,
                    <span key="course" className="block text-[13px] text-ink-600">
                        <span className="block font-medium text-ink-800">{request.course}</span>
                        {request.context && (
                            <span className="block text-[11.5px] text-ink-500">{request.context}</span>
                        )}
                    </span>,
                    <span key="note" className="block max-w-[260px] text-[13px] text-ink-600">
                        {request.note ?? '—'}
                    </span>,
                    <span key="requested" className="text-[13px] text-ink-500 tnum">
                        {request.requested}
                    </span>,
                ])}
            />
        </Card>
    );
}
