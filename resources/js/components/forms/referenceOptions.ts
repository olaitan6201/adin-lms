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
};

export type ReferenceOptionStatus = 'idle' | 'loading' | 'ready' | 'error';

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