<?php

namespace App\Services\Assessment;

use OpenSSLAsymmetricKey;
use RuntimeException;

/**
 * The `phsk` envelope: a SEB settings file sealed to one institutional certificate.
 *
 * SEB reads a file's four-byte prefix to decide how to open it, and `phsk` is the form where a fresh symmetric
 * key wraps the settings while the certificate only carries that key away
 * (https://safeexambrowser.org/developer/seb-file-format.html). A machine holding the matching private key reads
 * the settings; every other machine holds bytes it cannot open. That is the whole gain over the plain file — the
 * conditions stop being something a candidate can copy, edit and re-sign for a build the sitting never listed.
 * The key itself stays server-side, so sealing a file admits nobody on its own.
 *
 * The byte recipe is the one the shipped Windows client writes and reads, taken from
 * `DataFormats/BinarySerializer.cs`, `Cryptography/PublicKeySymmetricEncryption.cs` and
 * `Cryptography/PasswordEncryption.cs` of https://github.com/SafeExamBrowser/seb-win-refactoring rather than from
 * the prose pages describing it, because four details differ and the client is what a candidate actually runs:
 * the RNCryptor header is version 2 with options 1 instead of version 3, the key-length cell is little-endian
 * (`BitConverter.GetBytes`) instead of network order, the encryption salt is written before the authentication
 * salt, and the HMAC covers the whole envelope rather than the ciphertext alone.
 *
 * @see https://safeexambrowser.org/developer/seb-file-format.html
 */
final class SebCipher
{
    /** The four bytes telling a SEB client that a per-file key wraps the settings inside. */
    public const PREFIX = 'phsk';

    /** The block marker a pasted identity has to carry: a certificate, never a private key. */
    public const PEM_BEGIN = '-----BEGIN CERTIFICATE-----';

    public const PEM_END = '-----END CERTIFICATE-----';

    /** The per-file AES key length, and the size of each key the client derives from the password. */
    private const KEY_BYTES = 32;

    /** RNCryptor's two salts, and the AES-CBC vector — 8, 8 and one 16-byte block. */
    private const SALT_BYTES = 8;

    private const BLOCK_BYTES = 16;

    /** The rounds and digests the client's own writer uses: PBKDF2-HMAC-SHA1, then HMAC-SHA256 over the envelope. */
    private const ITERATIONS = 10000;

    private const HEADER = "\x02\x01";

    /**
     * Whether this text is an identity a sitting may be sealed to: a certificate block whose public key is RSA.
     *
     * An EC certificate parses and even verifies, and then has nothing to wrap a key with, so it is refused here
     * rather than at the download a whole hall depends on. A private key is refused by the same marker test: a
     * policy is not a vault, and pasting one in would put the secret where the file's own readers are.
     */
    public static function accepts(mixed $pem): bool
    {
        if (! is_string($pem) || ! str_starts_with($pem, self::PEM_BEGIN) || ! str_ends_with($pem, self::PEM_END)) {
            return false;
        }

        $public = openssl_pkey_get_public($pem);
        $details = $public === false ? false : openssl_pkey_get_details($public);

        return $details !== false
            && ($details['type'] ?? -1) === OPENSSL_KEYTYPE_RSA
            && isset($details['rsa']['n'], $details['rsa']['e']);
    }

    /**
     * The `phsk` block a candidate's SEB opens, before the gzip wrapper every `.seb` file carries.
     *
     * Each call draws a new key, so the same settings seal to different bytes every time they are written. That
     * is the point of a per-file key and it is why the encrypted download is not a stable artefact the way the
     * plain one is; the settings behind it still are.
     */
    public static function seal(string $document, string $certificate): string
    {
        $public = self::publicKey($certificate);
        $key = random_bytes(self::KEY_BYTES);
        $wrapped = self::wrap($key, $public);
        $settings = gzencode(SebConfig::PLAIN_PREFIX.$document, 9);

        return self::PREFIX.self::identity($public).pack('V', strlen($wrapped)).$wrapped
            .self::passwordSeal($settings, base64_encode($key));
    }

    /** The RSA-wrapped per-file key, padded the way the client unwraps it. */
    private static function wrap(string $key, OpenSSLAsymmetricKey $public): string
    {
        $wrapped = '';

        if (! openssl_public_encrypt($key, $wrapped, $public, OPENSSL_PKCS1_PADDING)) {
            throw new RuntimeException('The per-file key could not be wrapped in this sitting’s certificate.');
        }

        return $wrapped;
    }

    /**
     * The 20 bytes a client searches its certificate store with: SHA-1 over the PKCS#1 `RSAPublicKey` DER, which
     * is what the client hashes as `certificate.PublicKey.EncodedKeyValue.RawData`. Hashing the surrounding
     * SubjectPublicKeyInfo instead is a different value, and the client would find no identity to ask.
     */
    private static function identity(OpenSSLAsymmetricKey $public): string
    {
        $details = openssl_pkey_get_details($public);
        $rsa = $details === false ? null : ($details['rsa'] ?? null);

        if ($rsa === null) {
            throw new RuntimeException('This sitting’s certificate is not an RSA identity a client can be given.');
        }

        $body = self::integer($rsa['n']).self::integer($rsa['e']);

        return sha1("\x30".self::length(strlen($body)).$body, true);
    }

    /** One DER integer: the magnitude, with a leading zero only where the high bit would read as a sign. */
    private static function integer(string $bytes): string
    {
        $magnitude = ltrim($bytes, "\x00");

        if ($magnitude === '' || (ord($magnitude) & 0x80) === 0x80) {
            $magnitude = "\x00".$magnitude;
        }

        return "\x02".self::length(strlen($magnitude)).$magnitude;
    }

    /** A DER length cell: the value alone below 128, then the count of big-endian bytes that hold it. */
    private static function length(int $length): string
    {
        if ($length < 128) {
            return chr($length);
        }

        $bytes = '';

        while ($length > 0) {
            $bytes = chr($length & 0xFF).$bytes;
            $length >>= 8;
        }

        return chr(0x80 | strlen($bytes)).$bytes;
    }

    /**
     * One RNCryptor block as the client writes it: header, then the encryption salt, the authentication salt,
     * the vector and the ciphertext, then the HMAC over all of that.
     */
    private static function passwordSeal(string $payload, string $password): string
    {
        $encryptionSalt = random_bytes(self::SALT_BYTES);
        $authenticationSalt = random_bytes(self::SALT_BYTES);
        $vector = random_bytes(self::BLOCK_BYTES);
        $cipher = openssl_encrypt($payload, 'aes-256-cbc', self::derive($password, $encryptionSalt), OPENSSL_RAW_DATA, $vector);

        if ($cipher === false) {
            throw new RuntimeException('This sitting’s settings could not be encrypted.');
        }

        $envelope = self::HEADER.$encryptionSalt.$authenticationSalt.$vector.$cipher;

        return $envelope.hash_hmac('sha256', $envelope, self::derive($password, $authenticationSalt), true);
    }

    /** PBKDF2 with the HMAC-SHA1 the client's key derivation defaults to, not the SHA-256 a caller might expect. */
    private static function derive(string $password, string $salt): string
    {
        return hash_pbkdf2('sha1', $password, $salt, self::ITERATIONS, self::KEY_BYTES, true);
    }

    private static function publicKey(string $certificate): OpenSSLAsymmetricKey
    {
        $public = openssl_pkey_get_public($certificate);

        if ($public === false) {
            throw new RuntimeException('This sitting carries a certificate no client could be given.');
        }

        return $public;
    }
}
