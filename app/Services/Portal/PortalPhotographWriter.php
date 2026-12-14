<?php

namespace App\Services\Portal;

use App\Services\Roster\ProfilePhotograph;
use DomainException;
use Illuminate\Support\Facades\DB;

/**
 * The picture a learner's record carries, read out of the portal and held here.
 *
 * The file view publishes every object the portal stores, and only the ones a learner's record hangs a picture on
 * have somewhere to land: `student_photos` holds one JPEG per learner, and no register here keeps an application
 * slip or a statement of account. A row nothing points at is passed over rather than reported, since a list of
 * every document the institution stores would bury the handful an officer can act on.
 *
 * Where the bytes come from is not the portal's decision to make: the published link names a whole address, and
 * this pass reads its path on the installation's configured media host and nowhere else. The `files` row keyed
 * under this feed's own namespace is what the load remembers a picture by, and the portal's hash — a digest of an
 * object's path and timestamp rather than of its bytes — answers only "has the portal published this again",
 * which is what a replay asks before it spends a request. A picture held under the same token is left alone, so
 * an unchanged register reaches silence and a person's later erasure is not quietly undone.
 *
 * The bytes then go through the same normalisation an uploaded profile sheet runs, so a feed and a desk leave a
 * learner with one kind of row. A preview reads the portal and writes no register, which is what every other pass
 * already does and is what lets a preview report the counts the load will. A load that names no picture for any
 * learner says nothing at all, including when no host is configured: that is a setting rather than a row an
 * officer has to clear, and a register already at rest reaching silence is what makes a refusal worth reading.
 */
final class PortalPhotographWriter
{
    /** The ceiling {@see ProfilePhotograph} puts on the bytes it decodes, asked about before they are fetched. */
    private const int BYTES = 262144;

    private const string JPEG = 'image/jpeg';

    private const string PREFIX = 'data:image/jpeg;base64,';

    /** The `files` namespace this feed writes, kept apart from the object keys the upload desks mint. */
    private const string OBJECT = 'portal:';

    private const string VALIDATED = 'validated';

    public function __construct(
        private readonly PortalMediaFetcher $media,
        private readonly ProfilePhotograph $photograph,
    ) {}

    /**
     * @param  array<string, string>  $photographs  the portal's file keys mapped to the learner they belong to
     */
    public function write(PortalHydrationRun $run, PortalViewFeed $feed, array $photographs): void
    {
        $this->brand($run, $feed);
        if ($photographs === []) {
            return;
        }

        $host = $this->media->host();
        if ($host === null) {
            $count = count($photographs);
            $run->refuse('file_objects: the portal keeps a picture for '.$count.' '.($count === 1 ? 'learner' : 'learners').' and PORTAL_MEDIA_HOST names no host to read one from, which is a setting an officer makes once.');

            return;
        }

        $feed->walk($run, 'file_objects', function (PortalHydrationRun $run, PortalRow $row) use ($host, $photographs): void {
            $this->store($run, $host, $row, $photographs);
        });

        foreach (['files', 'student_photos'] as $table) {
            $run->record($table);
        }
    }

    /**
     * The institution's own mark, named rather than installed: branding is set by an officer at a sign-in, and a
     * feed has no actor to file it under.
     */
    private function brand(PortalHydrationRun $run, PortalViewFeed $feed): void
    {
        $feed->walk($run, 'institution', function (PortalHydrationRun $run, PortalRow $row): void {
            $logo = $row->optional('logo_file_key');
            if ($logo !== null) {
                $run->refuse($row->label().': the portal publishes '.$logo.' as its mark, which an officer sets on the operations desk.');
            }
        });
    }

    /**
     * @param  array<string, string>  $photographs
     */
    private function store(PortalHydrationRun $run, string $host, PortalRow $row, array $photographs): void
    {
        $student = $photographs[$row->required('file_key')] ?? null;
        if ($student === null) {
            return;
        }

        $mime = $row->required('mime_type');
        $size = $row->integer('byte_size') ?? 0;
        if ($mime !== self::JPEG || $size > self::BYTES) {
            $run->refuse($row->label().': the portal publishes it as '.$mime.' of '.$size.' bytes, and a learner picture here is a JPEG inside 256 KiB.');

            return;
        }

        $path = $this->path($run, $host, $row);
        if ($path !== null) {
            $this->hold($run, $path, $row, $student);
        }
    }

    /**
     * The path this installation reads the object from, or nothing when the published link is not one to follow.
     * A link the portal wrote is no instruction to send a request wherever it points, so the scheme, the host, the
     * credentials and the shape of the path are weighed here rather than left to the client.
     */
    private function path(PortalHydrationRun $run, string $host, PortalRow $row): ?string
    {
        $link = $row->optional('download_url');
        $parts = $link === null ? [] : (parse_url($link) ?: []);

        $path = (string) ($parts['path'] ?? '');
        $authority = strtolower((string) ($parts['host'] ?? '')).(isset($parts['port']) ? ':'.$parts['port'] : '');
        $plain = str_starts_with($path, '/') && ! str_starts_with($path, '//') && ! str_contains($path, '\\');
        $https = ($parts['scheme'] ?? '') === 'https' && ! isset($parts['user']) && ! isset($parts['pass']);

        if (! $https || ! $plain || $authority !== $host) {
            $run->refuse($row->label().': the portal links it as '.($link ?? 'nothing').', which is not an address this feed will be sent to.');

            return null;
        }

        return $path.(isset($parts['query']) ? '?'.$parts['query'] : '');
    }

    /**
     * @param  array<string, mixed>  $key
     */
    private function hold(PortalHydrationRun $run, string $path, PortalRow $row, string $student): void
    {
        $key = ['object_key' => self::OBJECT.$row->required('file_key')];
        $metadata = $this->metadata($row);
        if (DB::table('files')->where($key)->where('checksum', $metadata['checksum'])->exists()) {
            $run->place($row->view, 'files', $key, $metadata);

            return;
        }

        $jpeg = $this->picture($run, $path, $row);
        if ($jpeg === null || $run->place($row->view, 'files', $key, $metadata) === null) {
            return;
        }

        $run->place($row->view, 'student_photos', ['student_id' => $student], ['jpeg_base64' => $jpeg]);
    }

    private function picture(PortalHydrationRun $run, string $path, PortalRow $row): ?string
    {
        $bytes = $this->media->get($path);
        if ($bytes === null) {
            $run->refuse($row->label().': nothing is served behind the link the portal gives, so the learner is left with no picture from the feed.');

            return null;
        }

        try {
            // The importer's row ordinal means nothing for an object named by its key; the refusal names the row.
            return $this->photograph->normalise(self::PREFIX.base64_encode($bytes), 0);
        } catch (DomainException $rejected) {
            $run->refuse($row->label().': the bytes behind it are not a JPEG under 256 KiB at up to 1024 pixels wide, which is all a learner picture here can be.');

            return null;
        }
    }

    /**
     * The object as these registers describe one the installation holds.
     *
     * @return array<string, mixed>
     */
    private function metadata(PortalRow $row): array
    {
        $name = (string) preg_replace('/[^a-zA-Z0-9._-]/', '_', basename($row->required('file_name')));

        return [
            'filename' => mb_substr($name, 0, 191),
            'media_type' => self::JPEG,
            'size_bytes' => $row->integer('byte_size'),
            'checksum' => $row->required('sha256'),
            'validation_status' => self::VALIDATED,
        ];
    }
}
