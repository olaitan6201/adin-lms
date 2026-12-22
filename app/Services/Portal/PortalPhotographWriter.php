<?php

namespace App\Services\Portal;

use App\Models\PortalFeedRecord;
use Illuminate\Support\Facades\DB;

/**
 * The picture a learner's record carries, read out of the portal and held here.
 *
 * The file view publishes every object the portal stores, and only the ones a learner's record hangs a picture on
 * have somewhere to land, since `student_photos` holds one JPEG per learner and no register here keeps an
 * application slip. A row nothing points at is passed over rather than reported.
 *
 * The walk only notes what a row is owed, and {@see PortalPictureLanding} fetches and files it after
 * {@see PortalViewFeed::walk()} has released the portal's read transaction — a request made during the walk would
 * hold the publisher's snapshot open for the length of every learner behind it. Bytes the receipts say the portal has
 * not moved are left alone without a request: an unchanged register reaches silence, and a person's later erasure is
 * not quietly undone.
 */
final class PortalPhotographWriter
{
    /** The ceiling a learner picture is kept under, weighed before any request is made for its bytes. */
    private const int BYTES = 262144;

    private const string JPEG = 'image/jpeg';

    public function __construct(
        private readonly PortalMediaFetcher $media,
        private readonly PortalPictureLanding $landing,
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

        $waiting = [];
        $feed->walk($run, 'file_objects', function (PortalHydrationRun $run, PortalRow $row) use ($host, $photographs, &$waiting): void {
            $this->note($run, $host, $row, $photographs, $waiting);
        }, function (PortalHydrationRun $run) use (&$waiting): void {
            $this->landing->land($run, $waiting);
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
     * What the walk learns of one published object, so the request for its bytes can wait. An object is noted
     * under its own file key, which is what lets a batch run a second time after a deadlock note it again rather
     * than twice over.
     *
     * @param  array<string, string>  $photographs
     * @param  array<string, array{row: PortalRow, link: PortalMediaLink, student: string, resting: array{checksum: string, size: int}|null}>  $waiting
     */
    private function note(PortalHydrationRun $run, string $host, PortalRow $row, array $photographs, array &$waiting): void
    {
        $key = $row->required('file_key');
        $student = $photographs[$key] ?? null;
        if ($student === null) {
            return;
        }

        $mime = $row->required('mime_type');
        $size = $row->integer('byte_size') ?? 0;
        if ($mime !== self::JPEG || $size > self::BYTES) {
            $run->refuse($row->label().': the portal publishes it as '.$mime.' of '.$size.' bytes, and a learner picture here is a JPEG inside 256 KiB.');

            return;
        }

        $link = $row->optional('download_url');
        $address = PortalMediaLink::followable($link, $host);
        if ($address === null) {
            $run->refuse($row->label().': the portal links it as '.($link ?? 'nothing').', which is not an address this feed will be sent to.');

            return;
        }

        $waiting[$key] = ['row' => $row, 'link' => $address, 'student' => $student, 'resting' => $this->resting($row)];
    }

    /**
     * The picture these registers already hold for a portal row the publisher has not moved, or nothing when the
     * bytes still have to be asked for. Two things have to agree: the register must hold a digest this pass
     * computed from bytes it weighed — a checksum that repeats the portal's token was filled from a path and a
     * moment, so nothing about its bytes has been checked — and the receipt, read here because the same run
     * rewrites it when its batch closes, must still carry the payload of the row that placed the file.
     *
     * @return array{checksum: string, size: int}|null
     */
    private function resting(PortalRow $row): ?array
    {
        $held = DB::table('files')->where(PortalHeldPicture::key($row->required('file_key')))
            ->where('checksum', '!=', $row->required('sha256'))
            ->whereNotNull('size_bytes')
            ->first(['checksum', 'size_bytes']);
        if ($held === null) {
            return null;
        }

        $taken = PortalFeedRecord::query()->where('view', $row->view)
            ->where('key_digest', $row->keyDigest())
            ->value('payload_digest');

        return $taken !== null && $taken === $row->digest()
            ? ['checksum' => (string) $held->checksum, 'size' => (int) $held->size_bytes]
            : null;
    }
}
