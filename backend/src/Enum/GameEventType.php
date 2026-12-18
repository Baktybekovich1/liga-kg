<?php

namespace App\Enum;

enum GameEventType: string
{
    case Goal = 'goal';
    case Assist = 'assist';
    case YellowCard = 'yellow';
    case RedCard = 'red';
}
