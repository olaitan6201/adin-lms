<?php

namespace App\Services\Portal;

/**
 * A published file address, weighed against the host this installation reads objects from.
 *
 * The file view publishes a whole download URL, and a feed that fetched wherever a row pointed could be sent at any
 * address the portal invented, including one this installation's own network keeps open. So the scheme, the
 * credentials, the shape of the path and the authority are settled before anything is asked for, and a link that
 * fails any of them leaves nothing to read. The configured host is a bare authority, which makes a port part of it:
 * `:8443` on an allow-list that names the host alone is another host. Nothing here decides what to report — a
 * caller that knows the row names the refusal.
 */
final class PortalMediaLink
{
    private function __construct(public readonly string $path) {}

    /**
     * The path to read the object from on the allow-listed host, or nothing when the link is not one to follow.
     */
    public static function followable(?string $link, string $host): ?self
    {
        $parts = $link === null ? [] : (parse_url($link) ?: []);
        $path = (string) ($parts['path'] ?? '');
        $authority = strtolower((string) ($parts['host'] ?? '')).(isset($parts['port']) ? ':'.$parts['port'] : '');
        $plain = str_starts_with($path, '/') && ! str_starts_with($path, '//') && ! str_contains($path, '\\');
        $https = ($parts['scheme'] ?? '') === 'https' && ! isset($parts['user']) && ! isset($parts['pass']);

        if (! $https || ! $plain || $authority !== $host) {
            return null;
        }

        return new self($path.(isset($parts['query']) ? '?'.$parts['query'] : ''));
    }
}
