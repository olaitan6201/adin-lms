<?php

namespace App\Enums\Learning;

enum AttendanceMethod: string
{
    case Manual = 'manual';
    case Provider = 'provider';
    case CheckIn = 'check_in';
}
