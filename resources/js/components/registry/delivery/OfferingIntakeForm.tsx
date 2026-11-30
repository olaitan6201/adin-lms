import { useEffect, useState } from 'react';
import RecordForm, { field, type Field } from '@/components/academics/RecordForm';
import type { IntakeChoices, IntakeRoutes } from './intakeTypes';

/** Hand intake behind the header `New offering` action (prototype admin-delivery.js:31). */
export function OfferingIntakeForm({ routes }: { routes: IntakeRoutes }) {
    const [choices, setChoices] = useState<IntakeChoices | null>(null);
    const [lookup, setLookup] = useState('loading');

    useEffect(() => {
        const controller = new AbortController();
        setLookup('loading');
        loadChoices(routes.options, controller.signal, setChoices, setLookup);

        return () => {
            controller.abort();
        };
    }, [routes.options]);

    return (
        <div className="space-y-3">
            <p className="text-[13px] leading-relaxed text-ink-600">
                Registers an offering the registrar feed has not delivered yet. The course is chosen from the
                approved curriculum lookup and the server revalidates it on submit. The reference is typed once
                because it is the upstream identifier the feed later replays against.
            </p>
            {lookup === 'loading' && (
                <p role="status" className="text-[13px] text-ink-500">
                    Loading semesters and delivery modes…
                </p>
            )}
            {lookup === 'error' && (
                <p role="status" className="text-[13px] text-rose-700">
                    Semester and mode choices could not be loaded. The intake lookup endpoint has to answer
                    before a draft can be registered from this panel.
                </p>
            )}
            <IntakeFields routes={routes} choices={choices} />
        </div>
    );
}

async function loadChoices(
    href: string,
    signal: AbortSignal,
    setChoices: (choices: IntakeChoices) => void,
    setLookup: (state: string) => void,
) {
    try {
        const response = await fetch(href, {
            headers: { Accept: 'application/json' },
            credentials: 'same-origin',
            signal,
        });
        if (!response.ok) {
            setLookup('error');

            return;
        }
        const payload = (await response.json()) as IntakeChoices;
        setChoices(payload);
        setLookup('ready');
    } catch (error) {
        if (isFailure(error)) {
            setLookup('error');
        }
    }
}

function isFailure(error: unknown) {
    return !(error instanceof DOMException) || error.name !== 'AbortError';
}

function IntakeFields({ routes, choices }: { routes: IntakeRoutes; choices: IntakeChoices | null }) {
    const fields: Field[] = [
        {
            ...field('external_offering_id', 'Registrar offering reference'),
            maxLength: 128,
            description: 'Letters, digits and -_. : only, up to 128 characters; uniqueness is checked on submit.',
        },
        {
            name: 'curriculum_course_id',
            label: 'Approved curriculum course',
            lookup: routes.courses,
            description: 'Search by course code or title — chosen from approved entries, never typed from memory.',
        },
        {
            name: 'semester_id',
            label: 'Semester',
            options: (choices?.terms ?? []).map((term) => ({ id: term.value, name: term.label })),
            description: 'Served by the institution calendar lookup.',
        },
        { ...field('section', 'Section label'), maxLength: 191 },
        {
            name: 'delivery_mode',
            label: 'Delivery mode',
            options: (choices?.modes ?? []).map((mode) => ({ id: mode, name: mode })),
        },
    ];

    return (
        <RecordForm
            title="Register offering"
            action={routes.intake}
            fields={fields}
            preserveScroll
        />
    );
}
