<?php

namespace App\Enums;

enum ReferenceKind: string
{
    case Faculty = 'faculty';
    case Department = 'department';
    case Offering = 'offering';
}
