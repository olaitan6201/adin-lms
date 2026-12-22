<?php

namespace App\Services\Portal;

use App\Services\Roster\ProfilePhotograph;
use DomainException;

/**
 * The bytes behind a published file, digested as the object these registers keep.
 *
 * Nothing the feed declares about an object is kept here as a fact about it. The file view publishes a `sha256`
 * column, but the view computes it over the object's stored path and timestamp, so it answers only whether the
 * portal published the row again — it says nothing about the bytes. The digest this class produces is taken from
 * what the installation will actually hold, after the same normalisation an uploaded profile sheet runs, which is
 * the convention every other writer of a `files` row keeps: a person can weigh the object they read against the
 * fingerprint filed beside it.
 */
final class PortalHeldPicture
{
    private const string JPEG = 'image/jpeg';

    private const string PREFIX = 'data:image/jpeg;base64,';

    private const string VALIDATED = 'validated';

    /** The `files` namespace this feed writes, kept apart from the object keys the upload desks mint. */
    public const string OBJECT = 'portal:';

    public readonly string $checksum;

    public readonly int $sizeBytes;

    private function __construct(public readonly string $jpeg, string $bytes)
    {
        $this->checksum = hash('sha256', $bytes);
        $this->sizeBytes = strlen($bytes);
    }

    /**
     * The picture these bytes become.
     *
     * @throws DomainException why these bytes cannot be a learner's picture
     */
    public static function read(string $bytes, ProfilePhotograph $photograph): self
    {
        // The importer's row ordinal means nothing for an object named by its key; the caller names the row.
        $jpeg = $photograph->normalise(self::PREFIX.base64_encode($bytes), 0);

        return new self($jpeg, (string) base64_decode($jpeg, true));
    }

    /**
     * The natural key of the `files` row one published object becomes, in the portal's own file key.
     *
     * @return array<string, string>
     */
    public static function key(string $fileKey): array
    {
        return ['object_key' => self::OBJECT.$fileKey];
    }

    /**
     * The `files` row one held picture lands on, described by the bytes kept rather than by the bytes the portal
     * says it stored. The name is the portal's, so it is reduced to what these registers let a filename be.
     *
     * @return array<string, mixed>
     */
    public static function columns(string $name, string $checksum, int $size): array
    {
        $safe = (string) preg_replace('/[^a-zA-Z0-9._-]/', '_', basename($name));

        return [
            'filename' => mb_substr($safe, 0, 191),
            'media_type' => self::JPEG,
            'size_bytes' => $size,
            'checksum' => $checksum,
            'validation_status' => self::VALIDATED,
        ];
    }
}
