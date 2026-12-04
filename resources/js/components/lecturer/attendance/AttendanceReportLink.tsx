import { Icon } from '@/components/icons/Icon';
import { Action } from '@/components/ui/controls/Action';

/**
 * The attendance report is a CSV stream, so a plain download anchor is used instead of an
 * Inertia visit. Without a course the control stays visible and disabled with the reason.
 */
export function AttendanceReportLink({ href, small = false }: { href: string | null; small?: boolean }) {
    if (href === null) {
        return (
            <Action
                disabled
                icon="chart"
                variant="outline"
                title="Choose a course to export its attendance report."
            >
                Attendance report
            </Action>
        );
    }

    return (
        <a
            className={`btn btn-outline ${small ? 'btn-sm' : ''}`}
            download
            href={href}
        >
            <Icon name="chart" className="h-4 w-4" />
            <span>Attendance report</span>
        </a>
    );
}
