import { Form, Head } from '@inertiajs/react';
import { DeskHeading } from '@/components/academics/DeskHeading';
import { PortalField, SubmitButton } from '@/components/forms/PortalForm';
import { InsightPanel } from '@/components/overview/InsightPanel';

type OpenClass = {
    id: string;
    course: string;
    title: string;
    window: string;
    closing_in: number;
    marked: string | null;
};

type CheckInProps = {
    open: OpenClass[];
    store: string;
    flash: string | null;
};

function openCount(open: OpenClass[]) {
    if (open.length === 0) {
        return 'Nothing open at this minute';
    }

    return `${open.length} ${open.length === 1 ? 'class' : 'classes'} running now`;
}

function statusOf(klass: OpenClass) {
    if (klass.marked) {
        return `Already marked ${klass.marked}`;
    }

    return `Code closes in ${klass.closing_in} min`;
}

export default function CheckIn({ open, store, flash }: CheckInProps) {
    return (
        <main className="mx-auto w-full max-w-7xl p-4 md:p-6">
            <Head title="Check in to class" />
            <DeskHeading area="Learning" title="Check in to class">
                Type the session code your lecturer reads out. It marks you present for the class that is
                running now and records the time you sent it.
            </DeskHeading>
            <div className="grid items-start gap-5 xl:grid-cols-[minmax(0,2fr)_minmax(0,1fr)]">
                <div className="grid gap-5">
                    <InsightPanel title="Session code" subtitle={openCount(open)}>
                        {flash && (
                            <p role="status" className="mb-4 text-sm font-medium text-emerald-800">
                                {flash}
                            </p>
                        )}
                        <Form
                            action={store}
                            method="post"
                            className="grid gap-4"
                            resetOnError={['code']}
                        >
                            {({ errors, processing }) => (
                                <>
                                    <PortalField
                                        label="Code read out in class"
                                        name="code"
                                        error={errors.code}
                                        autoComplete="off"
                                        spellCheck={false}
                                        maxLength={24}
                                        placeholder="CSC101-A1B2C3"
                                    />
                                    <SubmitButton processing={processing}>
                                        {processing ? 'Checking in…' : 'Check in'}
                                    </SubmitButton>
                                </>
                            )}
                        </Form>
                    </InsightPanel>
                    <InsightPanel title="Your classes right now">
                        {open.length === 0 ? (
                            <p className="text-sm text-ink-600">
                                No class you are registered for is open at this minute. Codes only work while the
                                class is running.
                            </p>
                        ) : (
                            <ul className="divide-y divide-ink-100">
                                {open.map((klass) => (
                                    <li key={klass.id} className="flex flex-wrap items-center justify-between gap-3 py-3">
                                        <div className="min-w-0 flex-1 basis-48">
                                            <p className="text-xs text-ink-600">{klass.course} · {klass.window}</p>
                                            <h3 className="my-1 text-sm font-semibold text-ink-900">{klass.title}</h3>
                                        </div>
                                        <p className="text-xs text-ink-600">{statusOf(klass)}</p>
                                    </li>
                                ))}
                            </ul>
                        )}
                    </InsightPanel>
                </div>
                <InsightPanel title="If your code is refused">
                    <ul className="grid gap-3 text-sm leading-relaxed text-ink-600">
                        <li>
                            A code belongs to one class and stops working when that class ends, so check the
                            letters before the dash against the course you are in.
                        </li>
                        <li>
                            Already marked present, absent or excused means the register has a record for you.
                            Lecturers correct it; a second check-in cannot overwrite it.
                        </li>
                        <li>
                            If the lecturer has not issued a code yet, or your enrolment changed, they can mark
                            you from the register instead.
                        </li>
                    </ul>
                </InsightPanel>
            </div>
        </main>
    );
}
