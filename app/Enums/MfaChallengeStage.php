<?php

namespace App\Enums;

enum MfaChallengeStage: string
{
    case Choose = 'choose';
    case Setup = 'setup';
    case Challenge = 'challenge';
}
