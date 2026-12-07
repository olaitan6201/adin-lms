<?php

namespace App\Enums;

enum OfferingDeliveryMode: string
{
    case Online = 'online';
    case Blended = 'blended';
    case FaceToFace = 'face-to-face';

    /** The words a register or card shows for this delivery mode. */
    public function label(): string
    {
        return match ($this) {
            self::Online => 'Online',
            self::Blended => 'Blended',
            self::FaceToFace => 'Face to face',
        };
    }
}
