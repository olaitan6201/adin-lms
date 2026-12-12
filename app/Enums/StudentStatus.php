<?php

namespace App\Enums;

enum StudentStatus: string
{
    case Active = 'active';
    case Provisional = 'provisional';
    case OnLeave = 'on_leave';
    case Deferred = 'deferred';
    case Suspended = 'suspended';
    case Withdrawn = 'withdrawn';
    case Graduated = 'graduated';
}
