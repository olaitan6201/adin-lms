<?php

namespace App\Enums\Assessment;

/**
 * What the institution lets a peer score do to a mark.
 *
 * Advisory is the default and the safe answer: students read each other's work and the lecturer sees the
 * aggregate, and nothing a learner writes reaches `assessment_scores` on its own. Weighted means the lecturer
 * desk offers the peer aggregate as the figure to adopt — the lecturer still records the mark themselves, so a
 * peer score can never impersonate or overwrite a staff one.
 */
enum PeerInfluence: string
{
    case Advisory = 'advisory';
    case Weighted = 'weighted';

    /** Words the desk prints for this setting; no peer figure ever writes a mark on its own. */
    public function label(): string
    {
        return match ($this) {
            self::Advisory => 'Advisory only',
            self::Weighted => 'Offered to the marker',
        };
    }
}
