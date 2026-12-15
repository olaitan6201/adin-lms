<?php

namespace App\Services\Integrity;

use Throwable;
use ZipArchive;

/**
 * Recovers wording from an uploaded file with nothing but the extensions PHP already ships.
 *
 * An OOXML document is a zip of XML parts, and the platform already opens those parts to prove an upload
 * is what it claims to be (ResourceFileFormat::validatedMime). The same opening yields the text: read the
 * part, keep the character runs, drop the markup. A legacy .doc is an OLE binary and a PDF puts its words
 * through a content stream a human writes by hand, so neither is attempted here — the caller falls back to
 * the stored checksum and says so, rather than guessing at text and reporting a score nobody measured.
 */
final class DocumentText
{
    /** Zip parts whose text is the document, plus how each marks an end of line. */
    private const OFFICE = [
        'docx' => ['word/document.xml', '/<\/w:p>/'],
        'pptx' => ['ppt/slides/*.xml', '/<\/a:p>/'],
        'xlsx' => ['xl/sharedStrings.xml', '/<\/si>/'],
    ];

    /** Whether the wording of this extension is recovered from the file at all. */
    public function handles(string $extension): bool
    {
        return isset(self::OFFICE[strtolower($extension)]);
    }

    /** @return array{text: string, mode: string} */
    public function extract(string $extension, string $bytes): array
    {
        $ext = strtolower($extension);

        if (isset(self::OFFICE[$ext])) {
            return $this->archive($ext, $bytes);
        }

        if (! mb_check_encoding($bytes, 'UTF-8')) {
            return ['text' => '', 'mode' => 'unreadable'];
        }

        return ['text' => $bytes, 'mode' => 'text'];
    }

    /** @return array{text: string, mode: string} */
    private function archive(string $ext, string $bytes): array
    {
        $path = tempnam(sys_get_temp_dir(), 'originality');

        if ($path === false || file_put_contents($path, $bytes) === false) {
            return ['text' => '', 'mode' => 'unreadable'];
        }

        try {
            return $this->parts($ext, $path);
        } finally {
            @unlink($path);
        }
    }

    /** @return array{text: string, mode: string} */
    private function parts(string $ext, string $path): array
    {
        $archive = new ZipArchive;

        if ($archive->open($path, ZipArchive::RDONLY) !== true) {
            return ['text' => '', 'mode' => 'unreadable'];
        }

        try {
            $names = $this->names($archive, $ext);

            if ($names === []) {
                return ['text' => '', 'mode' => 'unreadable'];
            }

            $text = '';

            foreach ($names as $name) {
                $text .= $this->markup((string) $archive->getFromName($name), self::OFFICE[$ext][1])."\n";
            }

            return ['text' => $text, 'mode' => 'text'];
        } finally {
            $archive->close();
        }
    }

    /**
     * The parts that carry this document's wording, in reading order.
     *
     * @return list<string>
     */
    private function names(ZipArchive $archive, string $ext): array
    {
        [$pattern] = self::OFFICE[$ext];

        if (! str_contains($pattern, '*')) {
            return $archive->locateName($pattern) !== false ? [$pattern] : [];
        }

        $prefix = dirname($pattern).'/';
        $found = [];

        for ($index = 0; $index < $archive->numFiles; $index++) {
            $name = (string) $archive->getNameIndex($index);

            if (str_starts_with($name, $prefix) && str_ends_with($name, '.xml')) {
                $found[] = $name;
            }
        }

        natsort($found);

        return array_values($found);
    }

    /** XML to words: paragraph ends become newlines, tags fall away, entities come back. */
    private function markup(string $xml, string $break): string
    {
        try {
            $lines = preg_replace($break, "\n", $xml) ?? '';
            $body = preg_replace('/<[^>]+>/u', ' ', $lines) ?? '';
        } catch (Throwable) {
            return '';
        }

        $decoded = html_entity_decode($body, ENT_QUOTES | ENT_XML1, 'UTF-8');
        $spaced = preg_replace('/[ \t]+/u', ' ', $decoded) ?? '';

        return trim(preg_replace('/\s*\n\s*/u', "\n", $spaced) ?? '');
    }
}
