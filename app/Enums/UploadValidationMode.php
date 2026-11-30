<?php

namespace App\Enums;

/**
 * The check ResourceFileFormat actually applies to an extension, reported per allow-list group.
 */
enum UploadValidationMode: string
{
    case FileSignature = 'file-signature';
    case OfficePackage = 'office-package';
    case TextContent = 'text-content';
    case LinkScheme = 'link-scheme';
    case Unsupported = 'unsupported';

    /** What the allow-list panel says the validator does for this extension. */
    public function label(): string
    {
        return match ($this) {
            self::FileSignature => 'Signature checked',
            self::OfficePackage => 'Package parts checked',
            self::TextContent => 'Decoded as text',
            self::LinkScheme => 'Scheme checked',
            self::Unsupported => 'Not accepted',
        };
    }
}
