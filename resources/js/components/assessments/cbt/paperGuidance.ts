type Draft = {
    /** Whether the course offering has been chosen, which is what unlocks the item list. */
    hasOffering: boolean;
    /** Whether the examination item this sitting is for has been chosen. */
    hasItem: boolean;
    /** How many banks the paper is being built from. */
    banks: number;
    /** How many questions the paper carries. */
    questions: number;
    /** How many of those still carry no mark. */
    unmarked: number;
    /** Whether more has been assigned than the paper can reach. */
    over: boolean;
};

/**
 * The next step the drawer asks for while a sitting cannot be created, walked in the order the choices
 * depend on each other. The create button stays shut until the paper is whole, so this names what is missing.
 */
export function paperGuidance(draft: Draft): string {
    if (!draft.hasOffering) {
        return 'Choose the course offering this sitting is for.';
    }

    if (!draft.hasItem) {
        return 'Choose the examination item this sitting is for.';
    }

    if (draft.banks === 0) {
        return 'Choose the banks this paper is built from, then set what each one contributes.';
    }

    if (draft.questions === 0) {
        return 'Open a bank below and tick the questions this paper takes from it.';
    }

    if (draft.unmarked > 0) {
        const word = draft.unmarked === 1 ? 'question' : 'questions';

        return `Give a mark to the ${draft.unmarked} ${word} still without one.`;
    }

    if (draft.over) {
        return 'Bring the assigned marks within the total this paper can reach, or raise that total.';
    }

    return '';
}
