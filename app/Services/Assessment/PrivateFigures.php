<?php

namespace App\Services\Assessment;

use App\Models\File;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * The figures a question's rich text carries.
 *
 * Files sit privately on the academic disk and a `File` row is their only handle. The markdown stores the
 * unsigned canonical path, because a signature expires and a revision must not lose its picture; each
 * boundary that hands the text to a reader rewrites that path into a fresh signed URL good for a week, so
 * a paper left open on a phone keeps its figures. A figure is therefore readable by exactly the accounts
 * that can read the question citing it, with no second policy.
 */
class PrivateFigures
{
    private const DIRECTORY = 'assessments/figures';

    private const PATH = '/cbt/figures/';

    private const ROUTE = 'cbt.figures.show';

    private const SECONDS = 604800;

    private const VALIDATED = 'validated';

    private const UUID = '[0-9a-f]{8}(?:-[0-9a-f]{4}){3}-[0-9a-f]{12}';

    public function store(UploadedFile $upload): File
    {
        $file = File::forceCreate([
            'object_key' => self::DIRECTORY.'/'.$upload->hashName(),
            'filename' => mb_substr(
                preg_replace('/[^a-zA-Z0-9._-]/', '_', basename($upload->getClientOriginalName())),
                0,
                191,
            ),
            'media_type' => $upload->getMimeType(),
            'size_bytes' => $upload->getSize(),
            'checksum' => hash_file('sha256', $upload->getRealPath()),
            'validation_status' => self::VALIDATED,
        ]);
        abort_unless(Storage::disk('academic')->putFile(self::DIRECTORY, $upload, 'private'), 503);

        return $file;
    }

    /**
     * Take the upload an editor sent and answer with what it inserts.
     *
     * @param  mixed  $upload  the `figure` field a Form Request already validated.
     */
    public function upload(mixed $upload): JsonResponse
    {
        abort_unless($upload instanceof UploadedFile, 422, 'Attach the picture you want in the question.');
        $file = $this->store($upload);

        return response()->json([
            'src' => $this->path($file),
            'alt' => $file->filename,
        ])->header('Cache-Control', 'private, no-store');
    }

    /** The path the markdown stores and the upload reply hands back. */
    public function path(File $file): string
    {
        return self::PATH.$file->id;
    }

    /** Serve a figure inline, with the media type the upload was validated against. */
    public function inline(File $file): StreamedResponse
    {
        abort_unless(
            str_starts_with($file->object_key, self::DIRECTORY.'/') && $file->validation_status === self::VALIDATED,
            404,
        );

        return Storage::disk('academic')->response($file->object_key, $file->filename, [
            'Content-Type' => $file->media_type,
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    /**
     * Rewrite every figure reference in stored markdown into a freshly signed URL.
     */
    public function signed(?string $markdown): string
    {
        $expires = now()->addSeconds(self::SECONDS);

        return $this->replace($markdown, fn (string $id): string => URL::temporarySignedRoute(
            self::ROUTE,
            $expires,
            ['file' => $id],
        ));
    }

    /**
     * Rewrite any absolute or already signed figure URL back to the canonical path the column stores, so
     * an editor that posts its rendered text back cannot widen what is persisted.
     */
    public function canonical(?string $markdown): string
    {
        return $this->replace($markdown, fn (string $id): string => self::PATH.$id);
    }

    private function replace(?string $markdown, callable $write): string
    {
        // The query stops at the closing bracket of the markdown link, which the figure's own URL never
        // contains, so a signed reference collapses to the path alone instead of eating the bracket.
        $pattern = '#(?:https?://[^/\s"\']*)?'.preg_quote(self::PATH, '#').'('.self::UUID.')'
            .'(?:\?[^\s"\')]*)?#';

        return preg_replace_callback($pattern, fn (array $found): string => $write($found[1]), (string) $markdown) ?? '';
    }
}
