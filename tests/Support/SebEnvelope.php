<?php

namespace Tests\Support;

use RuntimeException;

/**
 * A throwaway SEB identity and a reader for the `phsk` envelope, so a test can open the file it just handed out.
 *
 * The split the platform lives on is reproduced here: only the certificate is ever posted to the desk, and the
 * private key stays in the test's hand, exactly where a candidate's exam machine keeps it. The envelope is opened
 * by the recipe the shipped Windows reader follows — outer gzip, `phsk`, a SHA-1 of the certificate's RSA key, an
 * int32 little-endian length, the RSA-wrapped key, then an RNCryptor block whose password is that key in Base64.
 *
 * The identity hash is walked out of the certificate's own SubjectPublicKeyInfo rather than recomposed from the
 * modulus and exponent: recomposing it in a test would only re-prove the service's arithmetic against itself,
 * while the parsed path fails if either side drifts from what a client hashes.
 */
final class SebEnvelope
{
    public const SEAL = 'phsk';

    public const PLAIN = 'plnd';

    public const KEY_BYTES = 32;

    /** RNCryptor: version 2, password option 1, and an HMAC-SHA256 trailing the ciphertext. */
    private const HEADER = "\x02\x01";

    private const SALT_BYTES = 8;

    private const BLOCK_BYTES = 16;

    private const MAC_BYTES = 32;

    private const HASH_BYTES = 20;

    private const ITERATIONS = 10_000;

    private const SHORTEST = 82;

    /**
     * A self-signed RSA identity no one else holds, as the PEM the desk accepts and the key the seat needs.
     *
     * @return array{certificate: string, privateKey: string}
     */
    public static function identity(): array
    {
        $config = ['config' => '/etc/ssl/openssl.cnf', 'digest_alg' => 'sha256', 'private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA];
        $key = openssl_pkey_new($config);

        if ($key === false) {
            throw new RuntimeException('This machine cannot mint a test identity: '.openssl_error_string());
        }

        $request = openssl_csr_new(['commonName' => 'SEB test hall'], $key, $config);
        $signed = $request === false ? false : openssl_csr_sign($request, null, $key, 365, $config);

        if ($signed === false || ! openssl_x509_export($signed, $certificate) || ! openssl_pkey_export($key, $privateKey)) {
            throw new RuntimeException('The test identity could not be signed: '.openssl_error_string());
        }

        return ['certificate' => $certificate, 'privateKey' => $privateKey];
    }

    /**
     * The four bytes a client reads first: `phsk` when a per-file key wraps the settings, `plnd` when nothing does.
     */
    public static function prefix(string $file): string
    {
        return substr(self::inflate($file), 0, 4);
    }

    /**
     * The envelope as a client reads it, before anything is decrypted.
     *
     * @return array{prefix: string, hash: string, keyLength: int, wrapped: string, header: string, block: string}
     */
    public static function read(string $file): array
    {
        return self::envelope(self::inflate($file));
    }

    /** The settings document inside a downloaded file, opened with the identity it was sealed to. */
    public static function document(string $file, string $privateKey): string
    {
        $prefixed = self::inflate($file);

        if (substr($prefixed, 0, 4) === self::SEAL) {
            $prefixed = self::inflate(self::unwrap($prefixed, $privateKey));
        }

        if (substr($prefixed, 0, 4) !== self::PLAIN) {
            throw new RuntimeException('A .seb file carries its settings behind the plain prefix.');
        }

        return substr($prefixed, 4);
    }

    /** The SHA-1 a client gets from a certificate: its RSA key as PKCS#1, which is the SPKI body it carries. */
    public static function fingerprint(string $certificatePem): string
    {
        $public = openssl_pkey_get_public($certificatePem);
        $details = $public === false ? false : openssl_pkey_get_details($public);

        if ($details === false || ! isset($details['key'])) {
            throw new RuntimeException('The certificate has no public half to hash.');
        }

        $cleaned = preg_replace('/-----.+?-----|\s+/', '', (string) $details['key']) ?? '';
        [$subject] = self::field(base64_decode($cleaned, true) ?: '', 0);
        [$algorithm, $cursor] = self::field($subject, 0);
        [$bitString] = self::field($subject, $cursor);
        $rsa = substr($bitString, 1);

        if ($algorithm === '' || $bitString === '' || ! str_starts_with($rsa, "\x30")) {
            throw new RuntimeException('This identity is not an RSA key a client could seal a file to.');
        }

        return sha1($rsa, true);
    }

    /** @param string $prefixed The downloaded file with its outer archive already opened. */
    private static function envelope(string $prefixed): array
    {
        if (substr($prefixed, 0, 4) !== self::SEAL) {
            throw new RuntimeException('This file is served plain, so it holds no envelope to read.');
        }

        $length = self::keyLength($prefixed);

        return [
            'prefix' => self::SEAL,
            'hash' => substr($prefixed, 4, self::HASH_BYTES),
            'keyLength' => $length,
            'wrapped' => substr($prefixed, 28, $length),
            'header' => substr($prefixed, 28 + $length, 2),
            'block' => substr($prefixed, 28 + $length),
        ];
    }

    /** Peel the seal with the seat's private key, then open the block the recovered key locks. */
    private static function unwrap(string $prefixed, string $privateKey): string
    {
        $seal = self::envelope($prefixed);
        $key = '';

        if (! openssl_private_decrypt($seal['wrapped'], $key, $privateKey, OPENSSL_PKCS1_PADDING)) {
            throw new RuntimeException('This seat has no private key for the identity this file is sealed to.');
        }

        return self::open($seal['block'], base64_encode($key));
    }

    /** The int32 little-endian length cell the shipped serializer writes ahead of the wrapped key. */
    private static function keyLength(string $prefixed): int
    {
        $cell = unpack('V', substr($prefixed, 24, 4));

        if (! is_int($cell[1] ?? null) || $cell[1] < 1 || $cell[1] > 4_096) {
            throw new RuntimeException('The envelope carries no key length a client could dial.');
        }

        return $cell[1];
    }

    /** RNCryptor with a password: the two salts and the IV head the block, the HMAC-SHA256 of all of it trails it. */
    private static function open(string $block, string $password): string
    {
        if (strlen($block) < self::SHORTEST || substr($block, 0, 2) !== self::HEADER) {
            throw new RuntimeException('The envelope is not the RNCryptor block SEB writes.');
        }

        $body = substr($block, 0, strlen($block) - self::MAC_BYTES);
        $encryption = self::derive($password, substr($block, 2, self::SALT_BYTES));
        $authentication = self::derive($password, substr($block, 10, self::SALT_BYTES));

        if (! hash_equals(hash_hmac('sha256', $body, $authentication, true), substr($block, -self::MAC_BYTES))) {
            throw new RuntimeException('The envelope failed its own HMAC, so its password is not the key it was sealed with.');
        }

        $settings = openssl_decrypt(substr($body, 34), 'aes-256-cbc', $encryption, OPENSSL_RAW_DATA, substr($block, 18, self::BLOCK_BYTES));

        if ($settings === false) {
            throw new RuntimeException('The settings would not decrypt: '.openssl_error_string());
        }

        return $settings;
    }

    /** PBKDF2-HMAC-SHA1 over 10,000 rounds, which is what .NET's Rfc2898DeriveBytes defaults to. */
    private static function derive(string $password, string $salt): string
    {
        $key = hash_pbkdf2('sha1', $password, $salt, self::ITERATIONS, self::KEY_BYTES, true);

        if (strlen($key) !== self::KEY_BYTES) {
            throw new RuntimeException('The block key could not be derived from this password.');
        }

        return $key;
    }

    /** The archive a .seb file is, opened once. */
    private static function inflate(string $bytes): string
    {
        $settings = gzdecode($bytes);

        if ($settings === false) {
            throw new RuntimeException('A .seb file is a gzip archive; this one is not readable.');
        }

        return $settings;
    }

    /** One DER field read at an offset: its contents, and where its next sibling starts. */
    private static function field(string $der, int $at): array
    {
        $marker = ord($der[$at + 1] ?? "\xff");
        $cursor = $at + 2;
        $length = $marker;

        if ($marker > 0x7F) {
            $length = 0;

            for ($step = 0; $step < ($marker & 0x7F); $step++) {
                $length = ($length << 8) + ord($der[$cursor + $step] ?? "\x00");
            }

            $cursor += $marker & 0x7F;
        }

        return [substr($der, $cursor, $length), $cursor + $length];
    }
}
