<?php

namespace App\Enums\Learning;

enum ClassAnnouncementAudience: string
{
    case None = 'none';
    case Students = 'students';
    case Guardians = 'guardians';
}
