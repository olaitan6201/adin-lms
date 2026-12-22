<?php

namespace Tests\Support;

use Illuminate\Support\Facades\Http;

/**
 * The media half of the feed: a host this installation may read, the bytes it serves, and the file row a learner's
 * record hangs on them.
 *
 * The picture is drawn here rather than kept in the repository — what these tests weigh is the shape the pass gives
 * an object, not its subject. The published token is spelled the way the portal view spells it, over the object's
 * path and its timestamp, so a fixture cannot slip into describing a fingerprint of bytes it never read.
 */
trait BuildsPortalPicture
{
    private const string HOST = 'eportal.test';

    private const string PATH = '/storage/pictures/FILE-0001.jpg';

    private const string MOMENT = '2026-12-01 09:00:00';

    /**
     * What the media host answers now, rather than what it answered when the stub was first registered: a stub
     * already in place keeps answering, so a fixture that wants a second picture has to move the bytes it hands out.
     */
    private string $served = '';

    private int $servedStatus = 200;

    /** The allow-listed host, serving every path behind it as the picture the published link points at. */
    private function allow(): void
    {
        $this->serve($this->jpeg());
    }

    /**
     * @param  string  $bytes  what the media host answers for a published link
     * @param  int  $status  the answer's status, for an object that is not there
     */
    private function serve(string $bytes, int $status = 200): void
    {
        $this->served = $bytes;
        $this->servedStatus = $status;
        config(['portal.media_host' => self::HOST]);
        Http::fake([
            'https://'.self::HOST.'*' => function () {
                return Http::response($this->served, $this->servedStatus);
            },
        ]);
    }

    /** Nothing behind the published link: the row exists and the bytes it points at do not. */
    private function serveNothing(): void
    {
        $this->serve('The object has left the storage disk.', 404);
    }

    /**
     * The learner's own record pointing at a picture the file view publishes.
     */
    private function publishPicture(string $link = 'https://'.self::HOST.self::PATH, string $mime = 'image/jpeg', int $bytes = 4096): void
    {
        PortalFeed::republish('students', ['student_code' => 'STU-000001'], ['photo_file_key' => 'FILE-0001']);
        PortalFeed::insert('file_objects', [$this->object('FILE-0001', 'FILE-0001.jpg', $mime, $bytes, $link)]);
    }

    /**
     * The same object published again, at a later timestamp and with the token that follows from it.
     */
    private function republishPicture(string $moment): void
    {
        PortalFeed::republish('file_objects', ['file_key' => 'FILE-0001'], [
            'updated_at' => $moment,
            'sha256' => $this->token(self::PATH, $moment),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function object(string $key, string $name, string $mime, int $bytes = 4096, ?string $link = null): array
    {
        return [
            'file_key' => $key,
            'file_name' => $name,
            'mime_type' => $mime,
            'byte_size' => $bytes,
            'sha256' => $this->token('/storage/pictures/'.$key.'.jpg'),
            'download_url' => $link ?? 'https://'.self::HOST.'/storage/pictures/'.$key.'.jpg',
            'updated_at' => self::MOMENT,
        ];
    }

    /**
     * The portal's change token for an object: a digest of where it is stored and when it was last written, so a
     * replay that finds it unchanged has nothing to ask about the bytes.
     */
    private function token(string $path = self::PATH, string $moment = self::MOMENT): string
    {
        return hash('sha256', $path.'|'.$moment);
    }

    /**
     * A synthetic JPEG, small enough to be a learner's picture and real enough to be decoded.
     */
    private function jpeg(int $edge = 64): string
    {
        $image = imagecreatetruecolor($edge, $edge);
        ob_start();
        imagejpeg($image);

        return (string) ob_get_clean();
    }
}
