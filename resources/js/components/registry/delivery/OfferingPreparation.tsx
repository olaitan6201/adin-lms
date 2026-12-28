import RecordForm, { field, type Field } from '@/components/academics/RecordForm';
import { Section } from '@/components/registry/Section';
import { modeLabels, type DeliveryOffering } from '@/types/registry/delivery';
import type { IntakeChoices } from './intakeTypes';

/** Where the drawer saves an offering's academic details and the course lookup it chooses from. */
export type PreparationLink = {
    href: string;
    courses: string;
};

export function OfferingPreparation({
    offering,
    link,
    choices,
}: {
    offering: DeliveryOffering;
    link: PreparationLink;
    choices: IntakeChoices;
}) {
    const currentCourse = offering.curriculum_course_id === null
        ? null
        : [offering.code, offering.title].filter(Boolean).join(' · ');

    return (
        <Section
            defaultOpen={offering.curriculum_course_id === null}
            summary={currentCourse ?? 'Choose an approved course, term, section and mode'}
            subtitle="The approved course, term, section and mode this offering teaches"
            title="Academic details"
        >
            <RecordForm
                title="Save academic details"
                action={link.href}
                fields={fields(offering, link, choices)}
                preserveScroll
            />
        </Section>
    );
}

function fields(
    offering: DeliveryOffering,
    link: PreparationLink,
    choices: IntakeChoices,
): Field[] {
    return [
        {
            name: 'curriculum_course_id',
            label: 'Approved curriculum course',
            lookup: link.courses,
            initial: offering.curriculum_course_id ?? '',
            initialLabel: [offering.code, offering.title].filter(Boolean).join(' · '),
            description: 'Search by course code or title — chosen from approved entries, never typed from memory.',
        },
        {
            ...field(
                'semester_id',
                'Semester',
                choices.terms.map((term) => ({ id: term.value, name: term.label })),
            ),
            initial: offering.semester_id ?? '',
            description: 'Chosen from the institution calendar.',
        },
        {
            ...field('section', 'Section'),
            initial: offering.section ?? '',
            maxLength: 191,
            description: 'The section label for this course and term.',
        },
        {
            ...field(
                'delivery_mode',
                'Delivery mode',
                choices.modes.map((mode) => ({ id: mode, name: modeLabels[mode] ?? mode })),
            ),
            initial: offering.mode ?? '',
            description: 'How the class meets; the lifecycle accepts only these modes.',
        },
    ];
}
