/** Validation messages as Laravel reports them: the field, or an indexed part of it. */
export type FormErrors = Record<string, string>;

/** Every key the authoring form owns, so an unexpected message is still shown to the lecturer. */
export const questionFields = [
    'course',
    'bank',
    'topic',
    'kind',
    'prompt',
    'options',
    'accepted',
    'gaps',
    'matching',
    'guide',
    'keywords',
];

function owns(field: string, key: string): boolean {
    return key === field || key.startsWith(`${field}.`);
}

/** The first message for a field, including one the server raised for an item inside it. */
export function fieldError(errors: FormErrors, field: string): string | undefined {
    return Object.entries(errors).find(([key]) => owns(field, key))?.[1];
}

/** The messages no field of this form claims, kept so a refusal is never swallowed. */
export function unclaimedErrors(errors: FormErrors): [string, string][] {
    return Object.entries(errors).filter(([key]) => !questionFields.some((field) => owns(field, key)));
}
