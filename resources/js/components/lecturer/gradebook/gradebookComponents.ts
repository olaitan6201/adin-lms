/** What each of the five components covers, in the words the lecturer reads beside its title. */
export const componentHints: Record<string, string> = {
    assignment: 'Assignments and quizzes, aggregated into one percentage',
    attendance: 'Participation compiled from the class register',
    manual: 'A single manually entered score',
    continuous: 'Practical or continuous assessment',
    exam: 'The final examination script',
};

export function componentHint(key: string): string {
    return componentHints[key] ?? 'Assessed component';
}

/** How the component's percentage is applied to the records the course owns. */
export function componentFootnote(key: string, weight: string, members: number): string {
    if (key !== 'assignment') {
        return 'Marked with a single score';
    }

    return members === 0
        ? `Every assignment set on this course shares this ${weight}% automatically`
        : `${members} assignment(s) on this course share this ${weight}% by their maxima`;
}

/** The institutional range the percentage must stay inside, as the lecturer reads it. */
export function componentLimit(ceiling: string | null, floor: string | null): string {
    if (ceiling !== null) {
        return `Up to ${ceiling}% of the course grade.`;
    }

    return floor === null ? '' : `At least ${floor}% of the course grade.`;
}
