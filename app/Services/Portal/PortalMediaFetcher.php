<?php

namespace App\Services\Portal;

use Illuminate\Support\Facades\Http;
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

    /**
     * The host this installation lets the feed read files from, as a bare authority, or nothing when it has not
     * named one. An installation with no host configured has no photographs, which is a setting rather than a
     * fault: every other view still loads.
     */
    public function host(): ?string
    {
        $configured = trim((string) config('portal.media_host'));
        if ($configured === '') {
            return null;
        }

        $authority = preg_replace('#^[a-z][a-z0-9+.-]*://#i', '', $configured);

        return rtrim((string) $authority, '/');
    }

    /**
     * The object's bytes, or nothing when the portal does not serve them. A row that will not read is the
     * writer's to report: one absent file is a fact about that learner, not a reason to stop a load.
     */
    public function get(string $path): ?string
    {
        try {
            $response = Http::baseUrl('https://'.$this->host())
                ->timeout(self::SECONDS)
                ->retry(self::ATTEMPTS, self::DELAY, throw: false)
                ->withoutRedirecting()
                ->get($path);
        } catch (Throwable) {
            return null;
        }

        return $response->successful() ? $response->body() : null;
    }
}
