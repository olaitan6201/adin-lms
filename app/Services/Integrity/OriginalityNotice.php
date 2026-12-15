<?php

namespace App\Services\Integrity;

/**
 * What a learner is told about originality checking before they hand in.
 *
 * The plan promised a notice at hand-in, and a notice has to be true on the installation it is read on: an
 * engine that was asked for but never configured must not be described as comparing the script. Only the
 * practice is stated here. A learner is never shown a score, a matched pair or another student's work — the
 * comparison is evidence for a human marker, read through the marking door, and the hand-in surface says as
 * much rather than leaving a student to guess what a similarity number does to their mark.
 */
final class OriginalityNotice
{
    public function __construct(private OriginalityEngines $engines) {}

    /**
     * @return array{checked: bool, headline: string, detail: string, limitation: string|null}
     */
    public function forLearner(): array
    {
        $checker = $this->engines->select();

        if ($checker === null || ! $checker->available()) {
            return [
                'checked' => false,
                'headline' => 'Your hand-in is read by your marker, and by nobody else.',
                'detail' => 'No similarity engine is running on this installation, so nothing here compares '
                    .'your script against the rest of the class.',
                'limitation' => null,
            ];
        }

        $capabilities = $checker->capabilities();

        return [
            'checked' => true,
            'headline' => 'Your hand-in is compared with the other hand-ins of this assignment.',
            'detail' => 'The comparison gives your marker a similarity estimate for this script. It never moves '
                .'your score on its own, and no decision is made from it without a person reading your work.',
            'limitation' => $capabilities->limitation,
        ];
    }
}
