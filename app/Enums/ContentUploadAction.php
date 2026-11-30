<?php

namespace App\Enums;

/**
 * Audit outcomes for the content upload allow-list: the stored change and the rejected write.
 */
enum ContentUploadAction: string
{
    case AllowListSaved = 'content.allowlist.saved';
    case UploadRejected = 'content.upload.rejected';
}
