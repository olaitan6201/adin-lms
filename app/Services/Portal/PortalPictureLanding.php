<?php

namespace App\Services\Portal;

use App\Services\Roster\ProfilePhotograph;
use DomainException;
use Illuminate\Support\Facades\DB;

/**
 * The pictures a walk noted, fetched and landed once its source snapshot has closed.
 *
 * {@see PortalPhotographWriter} decides which published objects a learner hangs a picture on and what those bytes
 * may be; this class asks the media host for them and files what answers. The asking waits for the walk to release
 * the portal because a request made inside its read transaction holds the publisher's snapshot open for the length
 * of every learner behind it.
 *
 * The landing takes a transaction of the registers' own, and writes the file, the picture and the receipt line that
 * names them as one. A learner picture is two rows, and a load interrupted between them leaves the registers holding
 * bytes a later pass reads as a picture already held: the resting check weighs the file row, so the host would never
 * be asked again and the learner would keep no portrait beside a record that says they do.
 */
final class PortalPictureLanding
{
    public function __construct(
        private readonly PortalMediaFetcher $media,
        private readonly ProfilePhotograph $photograph,
    ) {}

    /**
     * Each noted object, held in the order the walk reached it. The line its row was sealed on belongs to the batch
     * that read it and has long left the buffer, so it is opened again from that row before the bytes land. A row
     * that lands nothing has its line written at once, since the buffer holds nothing else waiting behind it — and
     * a line beside no record carries no payload, which is what leaves the next pass a reason to ask again.
     *
     * @param  array<string, array{row: PortalRow, link: PortalMediaLink, student: string, resting: array{checksum: string, size: int}|null}>  $waiting
     */
    public function land(PortalHydrationRun $run, array $waiting): void
    {
        foreach ($waiting as $picture) {
            $run->journal()->reading($picture['row']);
            $this->hold($run, $picture);
            $run->journal()->flush();
        }
    }

    /**
     * One noted object, filed with the line that names it. Bytes the publisher has not moved keep the digest these
     * registers already weighed and gain no picture row, since only the file was ever owed a refresh.
     *
     * @param  array{row: PortalRow, link: PortalMediaLink, student: string, resting: array{checksum: string, size: int}|null}  $picture
     */
    private function hold(PortalHydrationRun $run, array $picture): void
    {
        $held = $picture['resting'] ?? $this->ask($run, $picture['row'], $picture['link']);
        if ($held === null) {
            return;
        }

        DB::transaction(function () use ($held, $picture, $run): void {
            $row = $picture['row'];
            $file = $run->place($row->view, 'files', PortalHeldPicture::key($row->required('file_key')), PortalHeldPicture::columns($row->required('file_name'), $held['checksum'], $held['size']));
            if ($file !== null && $picture['resting'] === null) {
                $run->place($row->view, 'student_photos', ['student_id' => $picture['student']], ['jpeg_base64' => $held['jpeg']]);
            }

            $run->journal()->flush();
        });
    }

    /**
     * The bytes behind the published link, weighed against what a learner picture can be before anything is stored.
     *
     * @return array{checksum: string, size: int, jpeg: string}|null
     */
    private function ask(PortalHydrationRun $run, PortalRow $row, PortalMediaLink $link): ?array
    {
        $bytes = $this->media->get($link->path);
        if ($bytes === null) {
            $run->refuse($row->label().': nothing is served behind the link the portal gives, so the learner is left with no picture from the feed.');

            return null;
        }

        try {
            $object = PortalHeldPicture::read($bytes, $this->photograph);
        } catch (DomainException $rejected) {
            $run->refuse($row->label().': the bytes behind it are not a JPEG under 256 KiB at up to 1024 pixels wide, which is all a learner picture here can be.');

            return null;
        }

        return ['checksum' => $object->checksum, 'size' => $object->sizeBytes, 'jpeg' => $object->jpeg];
    }
}
