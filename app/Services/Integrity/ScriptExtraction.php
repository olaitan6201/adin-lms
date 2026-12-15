<?php

namespace App\Services\Integrity;

use App\Contracts\Integrity\OriginalityScript;
use App\Enums\Assessment\OriginalityCoverage;
use App\Enums\UploadValidationMode;
use App\Models\File;
use App\Models\SubmissionFile;
use App\Models\SubmissionVersion;
use App\Services\Learning\ResourceFileFormat;
use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * Assembles the one script a checker compares: the typed answer plus the wording of every attached file,
 * and the fingerprints that stand in where wording could not be read.
 *
 * Files are only read from the private academic disk, and only when their object key sits under the
 * assessment prefix the intake writes to — the guard PrivateScripts::download applies. A file the reader
 * will not open costs nothing here: the SHA-256 taken at upload already identifies it exactly.
 */
final class ScriptExtraction
{
    /** The directory PrivateScripts stores handed-in scripts under. */
    private const PREFIX = 'assessments/';

    public function __construct(
        private DocumentText $document,
        private ResourceFileFormat $formats,
    ) {}

    /**
     * The content fingerprint of a version, from stored columns only and without opening a file.
     *
     * A cohort member whose fingerprint is unchanged since its last signature cannot have started or
     * stopped matching anything, so the signature on file is still the answer.
     *
     * @param  list<File>|null  $files  the version's attachments, when the caller preloaded them
     */
    public function identity(SubmissionVersion $version, ?array $files = null): string
    {
        $parts = [trim((string) $version->body)];

        foreach ($files ?? $this->attachments($version) as $file) {
            $parts[] = (string) $file->checksum;
        }

        return hash('sha256', implode('|', $parts));
    }

    /** @param  list<File>|null  $attached  the version's attachments, when the caller preloaded them */
    public function read(SubmissionVersion $version, ?array $attached = null): OriginalityScript
    {
        $body = trim((string) $version->body);
        $words = $body;
        $parts = [$body];
        $files = [];
        $truncated = false;
        $ceiling = (int) config('integrity.max_text_bytes', 400000);

        foreach ($attached ?? $this->attachments($version) as $file) {
            $parts[] = (string) $file->checksum;
            [$mode, $text] = $this->wording($file);
            $files[] = ['name' => (string) $file->filename, 'bytes' => (int) $file->size_bytes, 'mode' => $mode];

            if ($text === '' || strlen($words) >= $ceiling) {
                continue;
            }

            $truncated = $truncated || strlen($words) + strlen($text) > $ceiling;
            $words .= "\n".substr($text, 0, max(0, $ceiling - strlen($words)));
        }

        return new OriginalityScript(
            versionId: $version->id,
            text: $words,
            coverage: $this->coverage($words, $files),
            identity: hash('sha256', implode('|', $parts)),
            files: $files,
            truncated: $truncated,
        );
    }

    /** @return list<File> */
    private function attachments(SubmissionVersion $version): array
    {
        return SubmissionFile::query()
            ->where('version_id', $version->id)
            ->with('file')
            ->get()
            ->pluck('file')
            ->filter()
            ->values()
            ->all();
    }

    /**
     * What wording this file yields, and what the reader calls the attempt.
     *
     * @return array{0: string, 1: string} mode and extracted text
     */
    private function wording(File $file): array
    {
        $extension = strtolower(pathinfo((string) $file->filename, PATHINFO_EXTENSION));
        $declared = $this->formats->validationFor($extension);

        if (! $this->document->handles($extension) && $declared !== UploadValidationMode::TextContent) {
            return ['checksum', ''];
        }

        if ((int) $file->size_bytes > (int) config('integrity.max_file_bytes', 8000000)) {
            return ['oversize', ''];
        }

        $bytes = $this->bytes($file);

        if ($bytes === null) {
            return ['unreadable', ''];
        }

        $read = $this->document->extract($extension, $bytes);

        return [$read['text'] === '' ? 'unreadable' : 'text', $read['text']];
    }

    /** The stored object, or null when it is missing, unreachable or outside the assessment prefix. */
    private function bytes(File $file): ?string
    {
        $key = (string) $file->object_key;

        if (! str_starts_with($key, self::PREFIX)) {
            return null;
        }

        try {
            return Storage::disk('academic')->get($key);
        } catch (Throwable) {
            return null;
        }
    }

    /** @param list<array{name: string, bytes: int, mode: string}> $files */
    private function coverage(string $words, array $files): OriginalityCoverage
    {
        if (trim($words) !== '') {
            return OriginalityCoverage::Text;
        }

        return $files === [] ? OriginalityCoverage::Absent : OriginalityCoverage::Checksum;
    }
}
