import { useState } from 'react';
import { localValue, shiftLocal, type ExamWindowBounds } from '../exams/localClock';
import type { SittingSettings } from '../exams/ExamWindowControls';
import type { CbtCopiedConfig, CbtDeskData } from '@/types/assessments/cbtDesk';

/**
 * The parts of a draft sitting the desk seeds and a previous sitting can supply: the window, the length
 * and the two orders. The window is held as the wall times the fields show, so copying a sitting carries
 * the length of its window and leaves the Opens time the lecturer chose.
 */
export function useCopiedSitting(defaults: CbtDeskData['defaults']): {
    bounds: ExamWindowBounds;
    onBounds: (bounds: ExamWindowBounds) => void;
    settings: SittingSettings;
    /** Bumped by a copy so the seeded length and order fields restart on the copied values. */
    revision: number;
    copy: (config: CbtCopiedConfig) => void;
} {
    const [bounds, setBounds] = useState<ExamWindowBounds>(() => ({
        opens: localValue(defaults.opensAt),
        closes: localValue(defaults.closesAt),
    }));
    const [settings, setSettings] = useState<SittingSettings>({
        durationSeconds: defaults.durationSeconds,
        shuffleChoices: false,
        shuffleQuestions: false,
    });
    const [revision, setRevision] = useState(0);

    function copy(config: CbtCopiedConfig) {
        setBounds((current) => ({
            opens: current.opens,
            closes: shiftLocal(current.opens, config.window_seconds),
        }));
        setSettings({
            durationSeconds: config.duration_seconds,
            shuffleChoices: config.shuffle_choices,
            shuffleQuestions: config.shuffle_questions,
        });
        setRevision((current) => current + 1);
    }

    return { bounds, onBounds: setBounds, settings, revision, copy };
}
