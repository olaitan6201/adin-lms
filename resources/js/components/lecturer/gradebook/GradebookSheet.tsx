import type { ReactNode } from 'react';
import { GradebookImport } from '@/components/lecturer/gradebook/GradebookImport';
import { sheetCells } from '@/components/lecturer/gradebook/GradebookSheetCells';
import { GradebookSheetToolbar } from '@/components/lecturer/gradebook/GradebookSheetToolbar';
import { Action } from '@/components/ui/controls/Action';
import { Table } from '@/components/ui/data-display/Table';
import { toast } from '@/components/ui/feedback/Toaster';
import { Card } from '@/components/ui/layout/Card';
import type {
    LecturerGradebookRow,
    LecturerGradebookSheet,
    LecturerGradebookStage,
} from '@/types/lecturer/gradebook';

type Props = {
    sheet: LecturerGradebookSheet;
    rows: LecturerGradebookRow[];
    stage: LecturerGradebookStage | '';
    term: string;
    changeStage: (stage: LecturerGradebookStage | '') => void;
    changeTerm: (term: string) => void;
    download: () => void;
    importUrl: string | null;
    publish: ReactNode;
};

/**
 * The prototype's score sheet card: second marker, download, the sheet upload and publish, the
 * state filter and student finder, and one column per assessment item with its ceiling.
 */
export function GradebookSheet({
    sheet,
    rows,
    stage,
    term,
    changeStage,
    changeTerm,
    download,
    importUrl,
    publish,
}: Props) {
    function secondMarker() {
        toast('Second marking is not available on this deployment.', 'amber');
    }

    const headings = [
        'Student',
        ...sheet.columns.map((column) => `${column.short} /${column.maximum}`),
        'Total',
        'Grade',
        'State',
    ];

    return (
        <Card
            title="Score sheet"
            subtitle={sheet.subtitle}
            actions={
                <>
                    <Action size="sm" icon="users" onClick={secondMarker}>
                        Second marker
                    </Action>
                    <Action size="sm" icon="sheet" onClick={download}>
                        Download sheet
                    </Action>
                    <GradebookImport url={importUrl} />
                    {publish}
                </>
            }
            bodyClassName="p-0"
        >
            <GradebookSheetToolbar
                stage={stage}
                term={term}
                changeStage={changeStage}
                changeTerm={changeTerm}
            />
            <Table
                columns={headings}
                rows={rows.map((row) => sheetCells(sheet.columns, row))}
                rowKeys={rows.map((row) => row.id)}
                scrollLabel="Gradebook score sheet"
                empty="No student matches this filter."
            />
        </Card>
    );
}
