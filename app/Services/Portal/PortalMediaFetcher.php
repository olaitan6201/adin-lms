<?php

namespace App\Services\Portal;

use Illuminate\Support\Facades\Http;
use Psr\Http\Message\StreamInterface;
use Throwable;

/**
 * The one place the feed asks the portal for the bytes behind a published file.
 *
 * The file view publishes a whole download URL, and a feed that fetched wherever a row pointed could be sent at
 * any address the portal invented, including one this installation's own network keeps open. So the outbound
 * host comes from configuration alone and this class is handed a path: {@see PortalMediaLink} weighs the published
 * link against {@see config('portal.media_host')} before anything is asked for, and a row naming another host
 * never reaches this call. Redirects are refused for the same reason — a redirect would carry the request past
 * the one host the allow-list approved.
 */
final class PortalMediaFetcher
{
    private const int SECONDS = 8;

    private const int ATTEMPTS = 2;

    private const int DELAY = 200;

    /** How far a read of one object is followed, which is the longest a learner's picture can be. */
    private const int CEILING = 262144;

    /** Bytes taken per read of a body whose length the host has not yet refused to state. */
    private const int CHUNK = 16384;

    /**
     * The host this installation lets the feed read files from, as a bare authority, or nothing when it has not
     * named one. An installation with no host configured has no photographs, which is a setting rather than a
     * fault: every other view still loads.
     *
     * Lower-cased because a published link's authority arrives lower-cased — {@see PortalMediaLink} weighs it that
     * way — and a host typed with capitals at an operator prompt is the same host the DNS answers to.
     */
    public function host(): ?string
    {
        $configured = trim((string) config('portal.media_host'));
        if ($configured === '') {
            return null;
        }

        $authority = preg_replace('#^[a-z][a-z0-9+.-]*://#i', '', $configured);

        return strtolower(rtrim((string) $authority, '/'));
    }

    /**
     * The object's bytes, or nothing when the portal does not serve them. A row that will not read is the
     * writer's to report: one absent file is a fact about that learner, not a reason to stop a load.
     *
     * The published row weighs its own declared size before a request is made, but that is the portal's word for
     * the object rather than a ceiling on what its host answers with. So the body is streamed and read only as far
     * as a picture can reach: one byte longer than the ceiling is handed back rather than swallowed whole, since
     * the caller weighs the bytes it is given and refuses them for the true reason.
     */
    public function get(string $path): ?string
    {
        $response = null;

        try {
            $response = Http::baseUrl('https://'.$this->host())
                ->timeout(self::SECONDS)
                ->retry(self::ATTEMPTS, self::DELAY, throw: false)
                ->withoutRedirecting()
                ->withOptions(['stream' => true])
                ->get($path);

            return $response->successful() ? $this->bounded($response->getBody()) : null;
        } catch (Throwable) {
            return null;
        } finally {
            // The bytes a caller receives are already a string, so the stream has nothing left to give: an object
            // longer than a picture keeps its socket open on whatever the host went on sending.
            $response?->close();
        }
    }

    /** Read no further than one learner's picture can reach, whatever the host is willing to send. */
    private function bounded(StreamInterface $body): string
    {
        $bytes = '';
        while (! $body->eof() && strlen($bytes) <= self::CEILING) {
            $bytes .= $body->read(self::CHUNK);
        }

        return $bytes;
    }
}
