export type ReferenceKind = 'faculty' | 'department' | 'offering';

export function referenceKind(scope: string | undefined): ReferenceKind | null {
    if (scope === 'faculty' || scope === 'department' || scope === 'offering') {
        return scope;
    }

    return null;
}

export type ReferenceOption = {
    value: string;
    label: string;
    description: string | null;
    /** The record uuid when the write value is an external code, so a picker can build a path link. */
    record?: string;
};

export type ReferenceOptionStatus = 'idle' | 'loading' | 'ready' | 'error';

/** A fixed allow-list the page already carries is filtered here instead of looked up. */
export function filterReferenceChoices(choices: ReferenceOption[], query: string): ReferenceOption[] {
    const term = query.trim().toLowerCase();
    if (term === '') {
        return choices;
    }

    return choices.filter(
        (choice) =>
            choice.label.toLowerCase().includes(term) || choice.value.toLowerCase().includes(term),
    );
}

export function referenceLookupMessage(
    status: ReferenceOptionStatus,
    tooShort: boolean,
    count: number,
    query: string,
): string | null {
    if (status === 'loading') {
        return 'Searching…';
    }
    if (status === 'error') {
        return 'Options could not be loaded. Keep typing to try again.';
    }
    if (tooShort && query.trim() !== '') {
        return 'Type at least 2 characters to search.';
    }
    if (status === 'ready' && count === 0) {
        return 'No matching records.';
    }

    return null;
}