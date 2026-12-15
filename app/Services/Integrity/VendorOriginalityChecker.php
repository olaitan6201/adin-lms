<?php

namespace App\Services\Integrity;

use App\Contracts\Integrity\OriginalityCapabilities;
use App\Contracts\Integrity\OriginalityChecker;
use App\Contracts\Integrity\OriginalityComparison;
use App\Contracts\Integrity\OriginalityIndex;
use App\Contracts\Integrity\OriginalityPair;
use App\Contracts\Integrity\OriginalityScript;
use App\Enums\Assessment\OriginalityCoverage;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * The seam for a paid provider, driven entirely by the `originality` block of config/services.php.
 *
 * Nothing about this class is a claim that a provider is present. With no base URL or no key it reports
 * itself unavailable, and the desk then says "checking unavailable" instead of showing a score nobody
 * measured; it makes no request, reads no file and throws nothing at hand-in.
 *
 * The exchange it expects, so an integrator can build against it rather than guess:
 *   POST {base}/v1/documents   {version, content_sha256, text}     -> {document_id}
 *   POST {base}/v1/compare     {subject: {...}, comparators: [...]} -> {score, matches: [{against, score, kind, phrases}]}
 * A cohort member is uploaded once and referred to by the identifier the provider returns, which is why
 * the upload result is persisted: the provider keeps the corpus, not this database.
 *
 * Two things are deliberately absent. No student name, matric number or file title is ever sent — the
 * provider sees a version identifier and text. And an `ai_score` in a provider's reply is ignored rather
 * than surfaced: claiming to detect machine-written text needs a model this application does not have,
 * and an unexamined number borrowed from a vendor would be a worse report than none.
 */
final class VendorOriginalityChecker implements OriginalityChecker
{
    public const ENGINE = 'vendor';

    private ?string $base;

    private ?string $key;

    public function __construct()
    {
        $this->base = trim((string) config('services.originality.base_url')) ?: null;
        $this->key = trim((string) config('services.originality.key')) ?: null;
    }

    public function engine(): string
    {
        return self::ENGINE;
    }

    /** Configured, syntactically a URL, and reachable as a policy the operator chose. */
    public function available(): bool
    {
        return $this->base !== null
            && $this->key !== null
            && filter_var($this->base, FILTER_VALIDATE_URL) !== false
            && in_array(parse_url($this->base, PHP_URL_SCHEME), ['http', 'https'], true);
    }

    public function capabilities(): OriginalityCapabilities
    {
        return $this->available()
            ? OriginalityCapabilities::vendor()
            : OriginalityCapabilities::unavailable(
                'A vendor engine is configured but no base URL and API key are present, so nothing was compared.',
            );
    }

    public function basisFor(string $identity): string
    {
        return hash('sha256', 'vendor-v1|'.$identity);
    }

    public function index(OriginalityScript $script): OriginalityIndex
    {
        $basis = $this->basisFor($script->identity);

        if ($script->coverage === OriginalityCoverage::Absent) {
            return new OriginalityIndex($script->versionId, $basis, [], $script->coverage);
        }

        $answer = $this->send((string) config('integrity.vendor.documents_path', '/v1/documents'), [
            'version' => $script->versionId,
            'content_sha256' => $script->identity,
            'text' => $script->text,
        ]);

        return new OriginalityIndex($script->versionId, $basis, [
            'document' => (string) ($answer['document_id'] ?? ''),
            'identity' => $script->identity,
            'files' => $script->files,
        ], $script->coverage);
    }

    /**
     * @param  list<OriginalityIndex>  $comparators
     */
    public function compare(
        OriginalityScript $subject,
        OriginalityIndex $index,
        array $comparators,
    ): OriginalityComparison {
        $ready = [];
        $unmeasured = [];

        foreach ($comparators as $comparator) {
            if ((string) ($comparator->payload['document'] ?? '') === '') {
                $unmeasured[] = $comparator->versionId;

                continue;
            }

            $ready[] = $comparator;
        }

        if ($ready === [] || (string) ($index->payload['document'] ?? '') === '') {
            return new OriginalityComparison(
                score: null,
                unmeasured: $unmeasured,
                note: 'The provider returned no document identifier, so this script was not compared.',
            );
        }

        $answer = $this->send((string) config('integrity.vendor.compare_path', '/v1/compare'), [
            'subject' => $index->payload['document'],
            'comparators' => array_map(
                fn (OriginalityIndex $other): array => [
                    'version' => $other->versionId,
                    'document' => $other->payload['document'],
                ],
                $ready,
            ),
        ]);

        return $this->read($answer, $unmeasured);
    }

    /**
     * @param  array<string, mixed>  $body
     * @return array<string, mixed>
     */
    private function send(string $path, array $body): array
    {
        $url = rtrim((string) $this->base, '/').$path;
        $timeout = max(1, (int) config('integrity.vendor.timeout', 20));

        try {
            $response = Http::timeout($timeout)
                ->withToken((string) $this->key)
                ->acceptJson()
                ->post($url, $body);
        } catch (ConnectionException $exception) {
            throw new RuntimeException('The originality provider could not be reached.', 0, $exception);
        }

        if ($response->failed()) {
            throw new RuntimeException('The originality provider refused the request ('.$response->status().').');
        }

        return (array) $response->json();
    }

    /** @param array<string, mixed> $answer @param list<string> $unmeasured */
    private function read(array $answer, array $unmeasured): OriginalityComparison
    {
        $pairs = [];

        foreach ((array) ($answer['matches'] ?? []) as $match) {
            $against = (string) ($match['against'] ?? '');
            $score = (int) round((float) ($match['score'] ?? 0));

            if ($against === '' || $score < 0 || $score > 100) {
                continue;
            }

            $pairs[] = new OriginalityPair(
                $against,
                $score,
                in_array($match['kind'] ?? OriginalityPair::TEXT, OriginalityPair::KINDS, true)
                    ? (string) $match['kind']
                    : OriginalityPair::TEXT,
                array_values(array_map('strval', (array) ($match['phrases'] ?? []))),
            );
        }

        usort($pairs, fn (OriginalityPair $a, OriginalityPair $b): int => $b->score <=> $a->score);
        $top = $pairs[0] ?? null;
        $stated = $answer['score'] ?? null;
        $score = $stated === null ? $top?->score : max(0, min(100, (int) round((float) $stated)));

        return new OriginalityComparison(
            score: $score,
            pairs: $pairs,
            unmeasured: $unmeasured,
            note: isset($answer['limitation']) ? (string) $answer['limitation'] : null,
        );
    }
}
