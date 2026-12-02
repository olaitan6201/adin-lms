import RecordForm, { field, type Field } from '@/components/academics/RecordForm';
import { modeLabels } from '@/types/registry/delivery';
import type { IntakeChoices, IntakeRoutes } from './intakeTypes';

/** Hand intake behind the header `New offering` action (prototype admin-delivery.js:31). */
export function OfferingIntakeForm({
    routes,
    choices,
    registered,
}: {
    routes: IntakeRoutes;
    choices: IntakeChoices;
    registered: () => void;
}) {
    return (
        <div className="space-y-3">
            <p className="text-[13px] leading-relaxed text-ink-600">
                Registers an offering the registrar feed has not delivered yet. The course is chosen from
                the approved curriculum lookup, the term, section and mode come from the institution's own
                lists, and the server revalidates every one of them on submit. The registrar reference is
                generated from the course, term and section you choose, so nothing here is typed.
            </p>
            <RecordForm
                title="Register offering"
                action={routes.intake}
                fields={fields(choices, routes)}
                preserveScroll
                resetOnSuccess
                onSuccess={registered}
            />
        </div>
    );
}

/** @returns The intake record: four values chosen from served lists, and a reference the server mints. */
function fields(choices: IntakeChoices, routes: IntakeRoutes): Field[] {
    return [
        {
            name: 'curriculum_course_id',
            label: 'Approved curriculum course',
            lookup: routes.courses,
            description: 'Search by course code or title — chosen from approved entries, never typed from memory.',
        },
        {
            ...field(
                'semester_id',
                'Semester',
                choices.terms.map((term) => ({ id: term.value, name: term.label })),
            ),
            description: 'Chosen from the institution calendar.',
        },
        {
            ...field(
                'section',
                'Section',
                choices.sections.map((label) => ({ id: label, name: `Section ${label}` })),
            ),
            description: 'Parallel classes of one course in one term carry different labels; a label already '
                + 'registered for the chosen course and term is refused on submit.',
        },
        {
            ...field(
                'delivery_mode',
                'Delivery mode',
                choices.modes.map((mode) => ({ id: mode, name: modeLabels[mode] ?? mode })),
            ),
            description: 'How the class meets; the lifecycle accepts only these modes.',
        },
    ];
}
