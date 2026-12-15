<?php

namespace App\Services\Learning;

use App\Models\File;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * The private disk's inline door: a stored file played where it stands, never handed over as a file to keep.
 *
 * A player does not read a recording from the front. It asks for the span behind the position bar, and a door
 * that answers 200 with the whole file cannot be seeked: the bar jumps, the clock plays on from what the
 * buffer already holds, and the reader cannot reach the part they asked for. The span is cut out of the same
 * signed, expiring address, so seeking reaches no further into a file than watching it already does.
 *
 * Every reply carries a callback, including the ones that write nothing: a streamed response without one
 * raises on send, which a status-only read of the reply never reaches.
 */
final class InlineStream
{
    private const DISK = 'academic';

    /** Bytes written per turn of the copy, so a long recording never holds the whole of it in memory. */
    private const CHUNK = 8192;

    /**
     * Answer a read of this file: the whole of it, or the single byte span the request asked for.
     *
     * @param  string|null  $header  the request's `Range` header
     */
    public function response(File $file, ?string $header): StreamedResponse
    {
        $size = (int) Storage::disk(self::DISK)->size($file->object_key);
        $span = $this->span($header, $size);

        if ($span === false) {
            return $this->refused($file, $size);
        }

        [$start, $end] = $span ?? [0, max($size - 1, 0)];
        $response = $this->reply($file, $span === null ? 200 : 206);
        $response->headers->set('Content-Length', (string) ($end - $start + 1));

        if ($span !== null) {
            $response->headers->set('Content-Range', "bytes $start-$end/$size");
        }

        $response->setCallback(fn () => $this->copy($file, $start, $end));

        return $response;
    }

    /**
     * The single byte span a `Range` header asks for: null when the whole file is wanted, false when the ask
     * cannot be met.
     *
     * A header this door does not understand — another unit, a second range, a shape that is not a range — is
     * ignored rather than guessed at, because the whole file is always a true answer and a span nobody asked
     * for is not.
     *
     * @return array{0: int, 1: int}|false|null
     */
    private function span(?string $header, int $size): array|false|null
    {
        if ($size < 1 || $header === null || ! str_starts_with($header, 'bytes=') || str_contains($header, ',')) {
            return null;
        }

        [$first, $last] = array_pad(explode('-', substr($header, 6), 2), 2, '');

        if ($first === '' && $last === '') {
            return null;
        }

        if (($first !== '' && ! ctype_digit($first)) || ($last !== '' && ! ctype_digit($last))) {
            return null;
        }

        // A suffix range names a length taken from the end, not an offset, so its span always ends on the last byte.
        $suffix = $first === '';
        $start = $suffix ? $size - min((int) $last, $size) : (int) $first;
        $end = $suffix || $last === '' || (int) $last >= $size ? $size - 1 : (int) $last;

        return $start >= $size || $start > $end ? false : [$start, $end];
    }

    /** An ask past the end of the file: the size is named so the player can clamp, and no bytes are sent. */
    private function refused(File $file, int $size): StreamedResponse
    {
        $response = $this->reply($file, 416);
        $response->headers->set('Content-Range', "bytes */$size");
        $response->headers->set('Content-Length', '0');

        return $response;
    }

    /** The headers a file is played with: its validated type, and nothing that invites saving it. */
    private function reply(File $file, int $status): StreamedResponse
    {
        $response = new StreamedResponse(fn () => null, $status);
        $headers = $response->headers;
        $fallback = preg_replace('/[^\w.-]+/', '_', $file->filename) ?: 'media';

        $headers->set('Content-Type', $file->media_type);
        $headers->set('Content-Disposition', $headers->makeDisposition('inline', $file->filename, $fallback));
        $headers->set('X-Content-Type-Options', 'nosniff');
        $headers->set('Cache-Control', 'private, no-store');
        $headers->set('Accept-Ranges', 'bytes');

        return $response;
    }

    /** Write the asked-for span and nothing around it. */
    private function copy(File $file, int $start, int $end): void
    {
        $stream = Storage::disk(self::DISK)->readStream($file->object_key);
        $remaining = $end - $start + 1;

        fseek($stream, $start);

        while ($remaining > 0 && ! feof($stream)) {
            $chunk = fread($stream, min(self::CHUNK, $remaining));

            if ($chunk === false || $chunk === '') {
                break;
            }

            echo $chunk;
            flush();
            $remaining -= strlen($chunk);
        }

        fclose($stream);
    }
}
