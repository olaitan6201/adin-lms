<?php

namespace App\Enums;

enum AuthenticatorStage: string
{
    case Challenge = 'challenge';
    case Setup = 'setup';
}
