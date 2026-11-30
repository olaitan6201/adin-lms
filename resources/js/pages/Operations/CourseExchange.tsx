import { Head } from '@inertiajs/react';
import type { ReferenceOption } from '@/components/forms/referenceOptions';
import { Alert, AlertDescription } from '@/components/ui/alert';
import { CourseHeader } from '@/components/learning/CourseHeader';
import { DownloadPackage } from '@/components/operations/exchange/DownloadPackage';
import { ExchangeCompatibility } from '@/components/operations/exchange/ExchangeCompatibility';
import { RestorePackage } from '@/components/operations/exchange/RestorePackage';
import { SearchableSelect } from '@/components/forms/SearchableSelect';
import { useCourseTransfer, type Format } from '@/hooks/operations/useCourseTransfer';
import { useState } from 'react';

type Props = {
    csrf: string;
    routes: { offerings: string };
    uploadLimit: number;
};

export default function CourseExchange({ csrf, routes, uploadLimit }: Props) {
    const [offering, setOffering] = useState('');
    const [summary, setSummary] = useState('');
    const [format, setFormat] = useState<Format>('native');
    const chosen = offering !== '';
    const { busy, error, message, transfer, clearFeedback } = useCourseTransfer(
        offering,
        format,
        chosen,
        summary,
    );

    function chooseOffering(option: ReferenceOption | null) {
        setOffering(option?.value ?? '');
        setSummary(option?.description ?? option?.label ?? '');
        clearFeedback();
    }

    return (
        <main className="course-page">
            <Head title="Course exchange" />
            <CourseHeader
                eyebrow="Teaching administration"
                title="Course exchange"
                description={<p>Move teaching content between offerings. Enrolments, posts, submissions and grades stay behind.</p>}
            />
            <div className="course-panel course-pad">
                <SearchableSelect
                    href={routes.offerings}
                    name="offering"
                    label="Offering"
                    hint="Search by course code, course title or external offering reference."
                    onSelect={chooseOffering}
                />
                <p>{summary || 'Choose the source for a download or the destination for a restore.'}</p>
            </div>
            <div className="grid gap-5 md:grid-cols-2">
                <DownloadPackage
                    format={format}
                    setFormat={setFormat}
                    busy={busy}
                    disabled={!chosen || busy}
                    onSubmit={(event) => transfer(event, false)}
                />
                <RestorePackage
                    csrf={csrf}
                    uploadLimit={uploadLimit}
                    disabled={!chosen || busy}
                    onSubmit={(event) => transfer(event, true)}
                />
            </div>
            <div role="status">{busy ? 'Transferring package…' : message}</div>
            {error && (
                <Alert variant="destructive">
                    <AlertDescription>{error}</AlertDescription>
                </Alert>
            )}
            <ExchangeCompatibility />
        </main>
    );
}
