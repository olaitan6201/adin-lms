import { Button } from '@/components/ui/button';
import type { FullscreenGate } from './lockdownWatchers';

const notes: Record<Exclude<FullscreenGate, 'not_required'>, string> = {
    waiting: 'This exam is sat in full screen. Entering it is yours to choose: the paper stays open and '
        + 'answerable either way, and leaving full screen is recorded.',
    engaged: 'The paper is in full screen. Leaving it is recorded, and you can return whenever you like.',
    left: 'You left full screen and this exam recorded it. Nothing here stops you answering — return to full '
        + 'screen when you are ready.',
    refused: 'Your browser would not give this paper full screen. The page records nothing about that refusal, '
        + 'and you may keep answering or try again.',
};

/**
 * The full-screen condition, stated beside the paper it belongs to.
 *
 * A browser only grants full screen from something the candidate did, so the condition is an invitation with a
 * control rather than a door: the paper is never held hostage for it.
 */
export function FullscreenNotice({ gate, onAsk }: {
    gate: FullscreenGate;
    onAsk: () => void;
}) {
    if (gate === 'not_required') {
        return null;
    }

    const label = gate === 'waiting' ? 'Enter full screen' : 'Return to full screen';

    return (
        <section
            aria-label="Full screen"
            className="space-y-2 border-t pt-2"
        >
            <p>{notes[gate]}</p>
            {gate !== 'engaged' && (
                <Button
                    type="button"
                    variant="outline"
                    size="sm"
                    onClick={onAsk}
                >
                    {label}
                </Button>
            )}
        </section>
    );
}
