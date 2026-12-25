<?php

namespace Tests\Support;

use ZipArchive;

/**
 * Bytes that genuinely are each format the institution allow-list claims to admit.
 *
 * The private validator trusts what libmagic reads rather than the extension, so a matrix over the claimed
 * formats needs real signatures rather than text in a renamed file. Each builder here is the shortest container
 * libmagic names for that format: hand-written headers for the media and office types, and an OLE2 compound
 * file with the stream Word and Excel are recognised from.
 */
trait UploadFixtures
{
    private const ENDOFCHAIN = 0xFFFFFFFE;

    private const FREESECT = 0xFFFFFFFF;

    public const PDF = "%PDF-1.7\n%\xE2\xE3\xCF\xD3\n1 0 obj\n<<>>\nendobj\ntrailer\n%%EOF\n";

    public const PNG = "\x89PNG\r\n\x1A\n"
        ."\x00\x00\x00\x0DIHDR\x00\x00\x00\x01\x00\x00\x00\x01\x08\x06\x00\x00\x00\x1F\x15\xC4\x89"
        ."\x00\x00\x00\x0AIDATx\x9Cc\x00\x01\x00\x00\x05\x00\x01\r\n\x2D\xB4"
        ."\x00\x00\x00\x00IEND\xAE\x42\x60\x82";

    public const JPEG = "\xFF\xD8\xFF\xE0\x00\x10JFIF\x00\x01\x01\x00\x00\x01\x00\x01\x00\x00\xFF\xD9";

    public const WEBM = "\x1A\x45\xDF\xA3\x42\x86\x81\x01\x42\xF7\x81\x01\x42\xF2\x81\x04\x42\xF3\x81\x42"
        ."\x42\x82\x84\x77\x65\x62\x6D\x42\x87\x81\x02\x42\x85\x81\x02\x18\x53\x80\x67";

    public const MP4 = "\x00\x00\x00\x18ftypisom\x00\x00\x02\x00isommp42\x00\x00\x00\x00";

    public const MP3 = 'ID3'."\x03\x00\x00\x00\x00\x00\x00"."\xFF\xFB\x90\x00";

    public const TEXT = "Week one reading list.\n";

    /** @return array<string, string> every claimed extension that a genuine file exists for */
    public static function genuineBytes(): array
    {
        return [
            'pdf' => self::PDF,
            'doc' => self::compoundFile('WordDocument'),
            'docx' => self::officePackage('word/document.xml'),
            'txt' => self::TEXT,
            'ppt' => self::compoundFile('PowerPoint Document'),
            'pptx' => self::officePackage('ppt/presentation.xml'),
            'xls' => self::compoundFile('Workbook'),
            'xlsx' => self::officePackage('xl/workbook.xml'),
            'csv' => "student,score\nADA,72\n",
            'png' => self::PNG,
            'jpg' => self::JPEG,
            'jpeg' => self::JPEG,
            'webp' => self::bitmap('UklGRiYAAABXRUJQVlA4IBoAAAAwAQCdASoBAAEAAMASJaQAA3AA/v7uqgAAAA=='),
            'mp3' => self::MP3,
            'wav' => self::riffWave(),
            'webm' => self::WEBM,
            'mp4' => self::MP4,
            'zip' => self::officePackage('unrelated/part.xml'),
            'py' => "print('lab one')\n",
            'c' => "int main(void) { return 0; }\n",
            'cpp' => "int main() { return 0; }\n",
            'java' => "class Lab {}\n",
            'js' => "export const lab = 1;\n",
            'ts' => "export const lab: number = 1;\n",
            'css' => ".lab { color: red; }\n",
            'json' => "{\"lab\": 1}\n",
            'sql' => "select id from modules;\n",
        ];
    }

    /** 88 bytes libmagic names audio/x-wav: an uncompressed mono header and an empty data chunk. */
    private static function riffWave(): string
    {
        return 'RIFF'.pack('V', 80).'WAVEfmt '.pack('V', 16).pack('v2', 1, 1)
            .pack('V2', 8000, 16000).pack('v2', 2, 16).'data'.pack('V', 44).str_repeat("\x00", 44);
    }

    private static function bitmap(string $encoded): string
    {
        return (string) base64_decode($encoded);
    }

    /** A zip package shaped like one office document: the content map plus the part that names it. */
    public static function officePackage(string $part): string
    {
        $path = tempnam(sys_get_temp_dir(), 'package');
        $archive = new ZipArchive;
        $archive->open($path, ZipArchive::OVERWRITE);
        $archive->addFromString('[Content_Types].xml', '<Types/>');
        $archive->addFromString($part, '<root/>');
        $archive->close();
        $bytes = (string) file_get_contents($path);
        unlink($path);

        return $bytes;
    }

    /**
     * The shortest OLE2 compound file that carries the named stream. Word and Excel are named from their
     * stream, so the container is built by hand rather than copied out of somebody's document.
     */
    public static function compoundFile(string $stream): string
    {
        $difat = pack('V', 0).str_repeat(pack('V', self::FREESECT), 108);
        $header = "\xD0\xCF\x11\xE0\xA1\xB1\x1A\xE1".str_repeat("\x00", 16)
            .pack('v3', 0x003E, 0x0003, 0xFFFE).pack('v2', 9, 6).str_repeat("\x00", 6)
            .pack('V3', 0, 1, 1).pack('V2', 0, 4096)
            .pack('V2', self::ENDOFCHAIN, 0).pack('V2', self::ENDOFCHAIN, 0).$difat;
        $body = "A {$stream} body for testing.\x00";
        $fat = pack('V3', 0xFFFFFFFD, self::ENDOFCHAIN, self::ENDOFCHAIN)
            .str_repeat(pack('V', self::FREESECT), 125);
        $directory = self::directoryEntry('Root Entry', 5, self::ENDOFCHAIN, 0, 1)
            .self::directoryEntry($stream, 2, 2, strlen($body))
            .str_repeat("\x00", 128 * 6);

        return $header.$fat.$directory.$body;
    }

    /** One 128-byte directory entry of the compound file. */
    private static function directoryEntry(
        string $name,
        int $type,
        int $start,
        int $length,
        int $child = self::FREESECT,
    ): string {
        $none = self::FREESECT;
        $label = mb_convert_encoding($name, 'UTF-16LE')."\x00\x00";

        return str_pad($label, 64, "\x00")
            .pack('v', strlen($label)).pack('C2', $type, 1).pack('V3', $none, $none, $child)
            .str_repeat("\x00", 36).pack('V', $start).pack('V2', $length, 0);
    }
}
