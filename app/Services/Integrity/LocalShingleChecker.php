<?php

namespace App\Services\Integrity;

use App\Contracts\Integrity\OriginalityCapabilities;
use App\Contracts\Integrity\OriginalityChecker;
use App\Contracts\Integrity\OriginalityComparison;
use App\Contracts\Integrity\OriginalityIndex;
use App\Contracts\Integrity\OriginalityPair;
use App\Contracts\Integrity\OriginalityScript;
use App\Enums\Assessment\OriginalityCoverage;

/**
 * The bundled engine: normalise the recovered wording into overlapping word n-grams, reduce them to a
 * MinHash signature and read the shared slots as a Jaccard estimate.
 *
 * A signature is a property of one script, never of the cohort, so a stored signature stays valid while the
 * wording does not change and a re-check costs one comparison rather than a re-read of every file. The
 * estimate is a sample too: 64 slots carry about 1/sqrt(64) — roughly twelve percent — error, which is why
 * the desk shows a score as evidence for a marker and never as a decision.
 *
 * Byte-identical submissions are settled on the stored checksum before any signature is consulted: exact,
 * free, and it catches the re-upload a sampled signature would only describe.
 */
final class LocalShingleChecker implements OriginalityChecker
{
    public const ENGINE = 'local_shingle';

    private int $slots;

    private int $length;

    private int $minimumWords;

    private int $reportable;

    private int $phraseLimit;

    private ShingleSignature $signature;

    public function __construct()
    {
        $this->slots = (int) config('integrity.signature_slots', 64);
        $this->length = (int) config('integrity.shingle_words', 4);
        $this->minimumWords = (int) config('integrity.minimum_words', 20);
        $this->reportable = (int) config('integrity.reportable_percent', 25);
        $this->phraseLimit = (int) config('integrity.shared_phrases', 6);
        $this->signature = new ShingleSignature($this->slots, $this->length);
    }

    public function engine(): string
    {
        return self::ENGINE;
    }

    public function available(): bool
    {
        return true;
    }

    public function capabilities(): OriginalityCapabilities
    {
        return OriginalityCapabilities::local();
    }

    public function basisFor(string $identity): string
    {
        return hash('sha256', 'shingles/'.$this->length.'/'.$this->slots.'|'.$identity);
    }

    public function index(OriginalityScript $script): OriginalityIndex
    {
        $words = $script->coverage === OriginalityCoverage::Text ? $this->signature->words($script->text) : [];
        [$slots, $origins, $cut] = $this->signature->signature($words);

        return new OriginalityIndex(
            $script->versionId,
            $this->basisFor($script->identity),
            [
                'slots' => $slots,
                'origins' => $origins,
                'words' => count($words),
                'truncated' => $cut || $script->truncated,
                'identity' => $script->identity,
                'files' => $script->files,
            ],
            $script->coverage,
        );
    }

    /** @param  list<OriginalityIndex>  $comparators */
    public function compare(
        OriginalityScript $subject,
        OriginalityIndex $index,
        array $comparators,
    ): OriginalityComparison {
        $mine = $this->slotsOf($index);
        $words = $this->signature->words($subject->text);
        $pairs = $unmeasured = $skipped = [];

        foreach ($comparators as $comparator) {
            $pair = $this->pair($comparator, $index, $mine, $words);

            if ($pair !== null) {
                $pairs[] = $pair;

                continue;
            }

            if ($comparator->coverage === OriginalityCoverage::Text) {
                $skipped[] = $comparator->versionId;
            } else {
                $unmeasured[] = $comparator->versionId;
            }
        }

        usort($pairs, fn (OriginalityPair $a, OriginalityPair $b): int => $b->score <=> $a->score);
        $top = $pairs[0] ?? null;
        $reportable = array_values(array_filter(
            $pairs,
            fn (OriginalityPair $pair): bool => $pair->isDuplicate() || $pair->score >= $this->reportable,
        ));

        return new OriginalityComparison(
            score: $top === null ? null : $top->score,
            pairs: $reportable,
            unmeasured: $unmeasured,
            skipped: $skipped,
            note: $this->note($index, $mine),
        );
    }

    /**
     * One script against one stored signature: an exact byte twin first, then the sampled wording match.
     *
     * @param  list<int>  $mine  the subject's signature slots
     * @param  list<string>  $words  the subject's normalised words
     */
    private function pair(
        OriginalityIndex $comparator,
        OriginalityIndex $subject,
        array $mine,
        array $words,
    ): ?OriginalityPair {
        $identity = (string) ($comparator->payload['identity'] ?? '');

        // Two versions with nothing readable in either are the same nothing, not a duplicated script.
        if ($comparator->coverage !== OriginalityCoverage::Absent && $identity !== '' && $identity === (string) ($subject->payload['identity'] ?? '')) {
            return new OriginalityPair($comparator->versionId, 100, OriginalityPair::DUPLICATE);
        }

        if ($comparator->coverage !== OriginalityCoverage::Text) {
            return null;
        }

        if ((int) ($comparator->payload['words'] ?? 0) < $this->minimumWords || count($words) < $this->minimumWords) {
            return null;
        }

        $agreed = $this->signature->agreement($mine, $this->slotsOf($comparator));
        $score = (int) round(100 * count($agreed) / max(1, $this->slots));

        if ($score === 0) {
            return new OriginalityPair($comparator->versionId, 0, OriginalityPair::TEXT);
        }

        [$phrases, $shared] = $this->signature->phrases(
            $agreed,
            (array) ($subject->payload['origins'] ?? []),
            $words,
            $this->phraseLimit,
        );

        return new OriginalityPair($comparator->versionId, $score, OriginalityPair::TEXT, $phrases, $shared);
    }

    /** @return list<int> */
    private function slotsOf(OriginalityIndex $index): array
    {
        return array_map('intval', (array) ($index->payload['slots'] ?? []));
    }

    /** Why the stated result rests on less than it appears to. */
    private function note(OriginalityIndex $index, array $mine): ?string
    {
        if ($index->coverage !== OriginalityCoverage::Text) {
            return 'The wording of this submission could not be read, so only an exact file match was tested.';
        }

        if ($mine === []) {
            return 'No wording was available to signature.';
        }

        if (! empty($index->payload['truncated'])) {
            return 'This script is longer than the engine signs, so only its opening was compared.';
        }

        return null;
    }
}
