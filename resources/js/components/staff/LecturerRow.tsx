import { Collapsible, CollapsibleContent, CollapsibleTrigger } from '@/components/ui/collapsible';
import { Button } from '@/components/ui/button';
import { Link } from '@inertiajs/react';
import { TransferDepartment } from '@/components/staff/TransferDepartment';

export type Staff = {
    id: string;
    staff_number: string;
    full_name: string;
    department: string;
    offerings: {
        value: string;
        label: string;
    }[];
};

export function LecturerRow({ lecturer, departmentOptionsHref }: {
    lecturer: Staff;
    departmentOptionsHref: string;
}) {
    return (
        <tbody>
            <tr>
                <td>
                    <strong>{lecturer.full_name}</strong>
                    <div className="font-mono text-xs text-ink-500">{lecturer.staff_number}</div>
                </td>
                <td>
                    <span className="sm:hidden">Department: </span>
                    {lecturer.department}
                </td>
                <td className="space-y-2">
                    <p>
                        <Link href={`/staff/${lecturer.id}/activity`} className="inline-flex min-h-9 items-center text-primary underline underline-offset-4">
                            View teaching activity
                        </Link>
                    </p>
                    <Collapsible>
                        <CollapsibleTrigger asChild>
                            <Button type="button" variant="outline" className="h-auto min-h-9 max-w-full whitespace-normal text-start">
                                Transfer department
                            </Button>
                        </CollapsibleTrigger>
                        <CollapsibleContent forceMount className="space-y-3 pt-3 data-[state=closed]:hidden">
                            <TransferDepartment
                                action={`/staff/${lecturer.id}/department`}
                                departmentOptionsHref={departmentOptionsHref}
                            />
                        </CollapsibleContent>
                    </Collapsible>
                    <Collapsible>
                        <CollapsibleTrigger asChild>
                            <Button type="button" variant="outline" className="h-auto min-h-9 max-w-full whitespace-normal text-start">
                                Teaching allocations ({lecturer.offerings.length})
                            </Button>
                        </CollapsibleTrigger>
                        <CollapsibleContent forceMount className="space-y-3 pt-3 data-[state=closed]:hidden">
                            {lecturer.offerings.length ? (
                                <ul className="list-inside list-disc">
                                    {lecturer.offerings.map((offering) => (
                                        <li key={offering.value}>{offering.label}</li>
                                    ))}
                                </ul>
                            ) : (
                                <p>No teaching allocations.</p>
                            )}
                        </CollapsibleContent>
                    </Collapsible>
                </td>
            </tr>
        </tbody>
    );
}
