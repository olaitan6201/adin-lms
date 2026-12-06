import { useMemo, useState } from 'react';
import type { MatchingPair, QuestionFormValues, QuestionKind } from '@/components/assessments/contracts';
import { gapSlots, type GapPanel } from './gapMarkers';
import { minimumMatchingPairs } from './MatchingEditor';

function startingPairs(initial?: Partial<QuestionFormValues>): MatchingPair[] {
    if (initial?.matching !== undefined && initial.matching.length > 0) {
        return initial.matching;
    }

    return Array.from({ length: minimumMatchingPairs }, () => ({ left: '', right: '' }));
}

/**
 * The stored answer lists, lined up with the blanks as they were saved.
 *
 * A revision opens with `gaps` positional, so each list takes the identity of the gap in the same
 * position. Answers the author places in the middle afterwards are keyed the same way.
 */
function seedAnswers(initial?: Partial<QuestionFormValues>): Record<string, string[]> {
    const seeded: Record<string, string[]> = {};
    const slots = gapSlots(initial?.prompt ?? '');
    const lists = initial?.gaps ?? [];

    slots.forEach((slot, index) => {
        seeded[slot.identity] = lists[index] ?? [];
    });

    return seeded;
}

/** Two answer lists compared without walking them, since an empty one and an absent one are the same draft. */
function listKey(values?: string[]): string {
    return (values ?? []).join('\n');
}

/** The same for a matching grid, where a half-filled row is still an edit the author made. */
function pairKey(pairs: MatchingPair[]): string {
    return pairs.map((pair) => `${pair.left}|${pair.right}`).join('\n');
}

/**
 * Every answer the authoring form holds, in one place.
 *
 * The kind sections come and go as the type changes, so the values live here rather than in the section
 * that posts them: moving from multiple choice to essay and back returns the options, and a gap placed in
 * the middle of a sentence leaves the answer lists after it holding what they held.
 */
export function useQuestionDraft(initial?: Partial<QuestionFormValues>) {
    const [kind, setKind] = useState<QuestionKind>(initial?.kind ?? 'mcq');
    const [draft, setDraftText] = useState(initial?.prompt ?? '');
    const [opened, setOpened] = useState<string | null>(null);
    const [answers, setAnswers] = useState<Record<string, string[]>>(() => seedAnswers(initial));
    const [choices, setChoices] = useState<string[]>(initial?.options ?? []);
    const [accepted, setAccepted] = useState(initial?.accepted ?? '');
    const [pairs, setPairs] = useState<MatchingPair[]>(startingPairs(initial));
    const [guide, setGuide] = useState(initial?.guide ?? '');
    const [keywords, setKeywords] = useState<string[]>(initial?.keywords ?? []);

    const panels: GapPanel[] = useMemo(() => gapSlots(draft), [draft]);

    /** How many answers each blank has, in the order of the question: what the blank itself reports. */
    const gapCounts = useMemo(
        () => panels.map((panel) => (answers[panel.identity] ?? []).length),
        [panels, answers],
    );
    const seeded = seedAnswers(initial);

    /**
     * Take what the editor holds, remembering the first thing it rendered.
     *
     * The editor writes stored prose back with its own spacing, so the text of a revision is measured
     * against that first rendering: an officer who opened a question only to read it has not started a
     * draft, and Escape may still close the drawer.
     */
    function setDraft(written: string) {
        setDraftText(written);
        setOpened((current) => current ?? written);
    }

    function editAnswers(identity: string, values: string[]): void {
        setAnswers((current) => ({ ...current, [identity]: values }));
    }

    const gapsComplete = panels.every((panel) => (answers[panel.identity] ?? []).length > 0);

    /** Anything the author changed since the drawer opened, which is what makes a draft worth saving. */
    const dirty =
        (opened !== null && opened !== draft) ||
        kind !== (initial?.kind ?? 'mcq') ||
        listKey(choices) !== listKey(initial?.options) ||
        accepted !== (initial?.accepted ?? '') ||
        pairKey(pairs) !== pairKey(startingPairs(initial)) ||
        listKey(keywords) !== listKey(initial?.keywords) ||
        guide !== (initial?.guide ?? '') ||
        panels.some((panel) => listKey(answers[panel.identity]) !== listKey(seeded[panel.identity]));

    return {
        kind,
        setKind,
        setDraft,
        panels,
        gapCounts,
        answers,
        editAnswers,
        gapsComplete,
        dirty,
        choices,
        setChoices,
        accepted,
        setAccepted,
        pairs,
        setPairs,
        guide,
        setGuide,
        keywords,
        setKeywords,
    };
}

export type QuestionDraft = ReturnType<typeof useQuestionDraft>;
