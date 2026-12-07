import { Icon } from '@/components/icons/Icon';

/**
 * The result sheet is a streamed file, so this is a plain anchor and not `Action`: `Action` renders an
 * Inertia `Link` whenever `href` is set, and an Inertia visit cannot stream a download. The house shape
 * is `components/lecturer/attendance/AttendanceReportLink.tsx`.
 */
export function ResultsSheetLink({ href }: { href: string }) {
    return (
        <a
            className="btn btn-outline"
            download
            href={href}
        >
            <Icon name="sheet" className="h-4 w-4" />
            <span>Download result sheet</span>
        </a>
    );
}
