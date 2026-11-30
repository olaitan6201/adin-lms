<?php

namespace App\Enums;

/**
 * Groups an institution may admit for lecture material uploads. Every extension listed here is
 * one ResourceFileFormat can actually check, so the panel never claims a type the server rejects.
 */
enum UploadRuleGroup: string
{
    case Documents = 'documents';
    case SlidesAndSheets = 'slides-sheets';
    case Images = 'images';
    case Audio = 'audio';
    case Video = 'video';
    case SourceCode = 'source-code';
    case LinksAndEmbeds = 'links-embeds';

    /** Executable and container types no institution setting may admit. */
    public const NEVER = [
        'exe', 'msi', 'bat', 'cmd', 'com', 'scr', 'jar', 'js_', 'apk', 'deb', 'rpm', 'dll', 'so', 'hta',
    ];

    /** @return list<string> */
    public function extensions(): array
    {
        return match ($this) {
            self::Documents => ['pdf', 'doc', 'docx', 'txt'],
            self::SlidesAndSheets => ['ppt', 'pptx', 'xls', 'xlsx', 'csv'],
            self::Images => ['png', 'jpg', 'jpeg', 'webp'],
            self::Audio => ['mp3', 'wav', 'webm'],
            self::Video => ['mp4', 'webm'],
            self::SourceCode => ['zip', 'py', 'c', 'cpp', 'java', 'js', 'ts', 'css', 'json', 'sql'],
            self::LinksAndEmbeds => [],
        };
    }

    public function admits(string $extension): bool
    {
        return in_array(strtolower($extension), $this->extensions(), true);
    }

    public function label(): string
    {
        return match ($this) {
            self::Documents => 'Documents',
            self::SlidesAndSheets => 'Slides and sheets',
            self::Images => 'Images',
            self::Audio => 'Audio',
            self::Video => 'Video',
            self::SourceCode => 'Source code',
            self::LinksAndEmbeds => 'Links and embeds',
        };
    }

    /** The non-file admission this group carries; every other group is defined by its extensions. */
    public function admitsLinks(): bool
    {
        return $this === self::LinksAndEmbeds;
    }
}
